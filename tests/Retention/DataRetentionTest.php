<?php

declare(strict_types=1);

namespace App\Tests\Retention;

use App\Retention\DataRetention;
use App\Tests\ResetsDatabase;
use App\Tests\UsesPhotos;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Retention rules from Changes §11.
 */
final class DataRetentionTest extends KernelTestCase
{
    use ResetsDatabase;
    use UsesPhotos;

    private Connection $connection;
    private DataRetention $retention;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->retention = self::getContainer()->get(DataRetention::class);
        $this->now = new \DateTimeImmutable('2026-12-31 12:00:00', new \DateTimeZone('UTC'));
        self::resetDatabase($this->connection);
        self::resetUploads();
    }

    public function testAppliesExactlyTheRetentionRules(): void
    {
        $this->createFixtures();

        $report = $this->retention->apply($this->now);

        self::assertSame(1, $report->deletedRequests);
        self::assertSame(1, $report->deletedStandaloneContactForms);
        self::assertFalse($report->dryRun);

        // Deleted: the old unprocessed request with its contact form, the old standalone contact form.
        self::assertSame(
            ['KF-KEEP-RECENT', 'KF-KEEP-WEEK', 'KF-REQ-CANCELLED', 'KF-REQ-RECENT', 'KF-REQ-WITH-ORDER'],
            $this->connection->fetchFirstColumn('SELECT number FROM contact_form ORDER BY number'),
        );
        self::assertSame(
            ['AN-CANCELLED', 'AN-RECENT', 'AN-WITH-ORDER'],
            $this->connection->fetchFirstColumn('SELECT number FROM service_request ORDER BY number'),
        );

        // IP addresses remain only on rows younger than 7 days.
        self::assertSame(
            ['KF-KEEP-RECENT'],
            $this->connection->fetchFirstColumn('SELECT number FROM contact_form WHERE ip_address IS NOT NULL'),
        );
        // KF-KEEP-WEEK, KF-REQ-WITH-ORDER and KF-REQ-RECENT. KF-REQ-CANCELLED had no IP,
        // the deleted rows are not counted because deletions run first.
        self::assertSame(3, $report->anonymizedIpAddresses);
    }

    public function testDryRunReportsTheSameNumbersAndChangesNothing(): void
    {
        $this->createFixtures();
        $before = $this->connection->fetchAllAssociative('SELECT number, ip_address FROM contact_form ORDER BY number');

        $dryRun = $this->retention->apply($this->now, dryRun: true);

        self::assertTrue($dryRun->dryRun);
        self::assertSame($before, $this->connection->fetchAllAssociative('SELECT number, ip_address FROM contact_form ORDER BY number'));

        $real = $this->retention->apply($this->now);
        self::assertSame(
            [$real->deletedRequests, $real->deletedStandaloneContactForms, $real->anonymizedIpAddresses],
            [$dryRun->deletedRequests, $dryRun->deletedStandaloneContactForms, $dryRun->anonymizedIpAddresses],
        );
    }

    public function testSecondRunHasNothingLeftToDo(): void
    {
        $this->createFixtures();
        $this->retention->apply($this->now);

        self::assertTrue($this->retention->apply($this->now)->isEmpty());
    }

    public function testCommandRunsAndSupportsDryRun(): void
    {
        $this->insertContactForm('KF-OLD', daysAgo: 400, ip: '198.51.100.1');

        self::assertNotNull(self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:cleanup-expired-data'));

        $tester->execute(['--dry-run' => true]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('dry run', $tester->getDisplay());
        self::assertSame(1, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM contact_form'));

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Expired data cleaned up', $tester->getDisplay());
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM contact_form'));
    }

    public function testDeletesPhotosOfDeletedRequestsAndOrphanedFiles(): void
    {
        $old = $this->insertRequest('AN-OLD-OPEN', 'OPEN', $this->insertContactForm('KF-REQ-OLD', daysAgo: 31, ip: null), daysAgo: 31);
        $recent = $this->insertRequest('AN-RECENT', 'OPEN', $this->insertContactForm('KF-REQ-RECENT', daysAgo: 29, ip: null), daysAgo: 29);
        $this->insertImage($old, 'AN-OLD-OPEN_1.png');
        $this->insertImage($old, 'AN-OLD-OPEN_2.png', position: 2);
        $this->insertImage($recent, 'AN-RECENT_1.png');
        // Files without a record: an old leftover and one that is being saved right now.
        $this->writeFile('LEFTOVER.png', $this->now->modify('-2 hours'));
        $this->writeFile('IN-PROGRESS.png', $this->now->modify('-10 minutes'));

        // Dry run: exact numbers, but every file is still there.
        $dryRun = $this->retention->apply($this->now, dryRun: true);
        self::assertSame(2, $dryRun->deletedImages);
        self::assertSame(1, $dryRun->deletedOrphanedImageFiles);
        self::assertCount(5, self::uploadedFiles());

        $report = $this->retention->apply($this->now);

        self::assertSame(2, $report->deletedImages);
        self::assertSame(1, $report->deletedOrphanedImageFiles);
        self::assertSame(['AN-RECENT_1.png', 'IN-PROGRESS.png'], self::uploadedFiles());
        self::assertSame(['AN-RECENT_1.png'], $this->connection->fetchFirstColumn('SELECT filename FROM request_image'));
    }

    /**
     * Ages are relative to $this->now (2026-12-31 12:00 UTC).
     */
    private function createFixtures(): void
    {
        // Standalone contact forms (from /kontakt).
        $this->insertContactForm('KF-DELETE-OLD', daysAgo: 31, ip: '198.51.100.1');   // deleted
        $this->insertContactForm('KF-KEEP-WEEK', daysAgo: 8, ip: '198.51.100.2');     // kept, IP removed
        $this->insertContactForm('KF-KEEP-RECENT', daysAgo: 6, ip: '198.51.100.3');   // kept with IP

        // Unprocessed request older than 30 days: deleted with its contact form.
        $this->insertRequest('AN-OLD-OPEN', 'OPEN', $this->insertContactForm('KF-REQ-OLD', daysAgo: 31, ip: '198.51.100.4'), daysAgo: 31);

        // Old but processed: it had an order (cancelled again, so the request is OPEN). Kept.
        $requestId = $this->insertRequest('AN-WITH-ORDER', 'OPEN', $this->insertContactForm('KF-REQ-WITH-ORDER', daysAgo: 40, ip: '198.51.100.5'), daysAgo: 40);
        $this->connection->executeStatement(
            "INSERT INTO service_order (number, service_request_id, estimated_price, inbound_tracking_number, inbound_label_invoice_number, terms_version, status, created_at)
             VALUES ('AU-CANCELLED', :request, 10, 't', 'i', '2026-11-26', 'CANCELLED', :created)",
            ['request' => $requestId, 'created' => $this->ago(39)],
        );

        // Old but cancelled request: counts as processed (Changes §11). Kept.
        $this->insertRequest('AN-CANCELLED', 'CANCELLED', $this->insertContactForm('KF-REQ-CANCELLED', daysAgo: 45, ip: null), daysAgo: 45);

        // Open request younger than 30 days: kept, IP removed.
        $this->insertRequest('AN-RECENT', 'OPEN', $this->insertContactForm('KF-REQ-RECENT', daysAgo: 29, ip: '198.51.100.6'), daysAgo: 29);
    }

    private function insertContactForm(string $number, int $daysAgo, ?string $ip): int
    {
        return self::fetchInt($this->connection,
            "INSERT INTO contact_form (number, first_name, last_name, street, postal_code, city, country, mobile_phone, email, source, ip_address, created_at)
             VALUES (:number, 'Test', 'Person', 'Weg 1', '12345', 'Ort', 'Land', '0170 0000000', 'test@example.com', 'WEB', :ip, :created)
             RETURNING id",
            ['number' => $number, 'ip' => $ip, 'created' => $this->ago($daysAgo)],
        );
    }

    private function insertRequest(string $number, string $status, int $contactFormId, int $daysAgo): int
    {
        return self::fetchInt($this->connection,
            "INSERT INTO service_request (number, type, device, description, status, created_at, contact_form_id)
             VALUES (:number, 'REPAIR', 'Gerät', 'Beschreibung', :status, :created, :contact)
             RETURNING id",
            ['number' => $number, 'status' => $status, 'created' => $this->ago($daysAgo), 'contact' => $contactFormId],
        );
    }

    private function insertImage(int $requestId, string $filename, int $position = 1): void
    {
        $this->connection->executeStatement(
            "INSERT INTO request_image (service_request_id, position, filename, mime_type, size, created_at)
             VALUES (:request, :position, :filename, 'image/png', 1, :created)",
            ['request' => $requestId, 'position' => $position, 'filename' => $filename, 'created' => $this->ago(30)],
        );
        $this->writeFile($filename, $this->now->modify('-30 days'));
    }

    private function writeFile(string $filename, \DateTimeImmutable $modifiedAt): void
    {
        if (!is_dir(self::uploadDir())) {
            mkdir(self::uploadDir(), 0o700, true);
        }
        $path = self::uploadDir().'/'.$filename;
        file_put_contents($path, 'x');
        touch($path, $modifiedAt->getTimestamp());
    }

    private function ago(int $days): string
    {
        return $this->now->modify(\sprintf('-%d days', $days))->format(\DateTimeInterface::ATOM);
    }
}
