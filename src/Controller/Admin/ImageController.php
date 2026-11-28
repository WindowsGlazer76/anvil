<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\RequestImage;
use App\Upload\RequestImageStorage;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the photos of requests to the admin area only (ADR-018). The file is looked
 * up through its database record, so only known files can be requested.
 */
#[Route('/admin/fotos')]
final class ImageController extends AbstractAdminController
{
    #[Route('/{filename}', name: 'admin_image', requirements: ['filename' => '[A-Za-z0-9._-]+'], methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['filename' => 'filename'])] RequestImage $image, RequestImageStorage $storage): Response
    {
        if (!$storage->exists($image->getFilename())) {
            throw $this->createNotFoundException('Image file is missing.');
        }

        $response = new BinaryFileResponse($storage->path($image->getFilename()));
        // Type from the record (checked on upload), never guessed again from the file.
        $response->headers->set('Content-Type', $image->getMimeType());
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $image->getFilename()));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Uploaded content: no scripts, no embedding, even if a file were crafted.
        $response->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self'; sandbox");
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
