<?php

declare(strict_types=1);

/*
 * Code style for Anvil (ADR-017): Symfony coding standard, checked in CI.
 *
 *   composer cs       check only, shows a diff
 *   composer cs:fix   apply the fixes
 */

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/migrations', __DIR__.'/config'])
    ->append([__FILE__, __DIR__.'/bin/console', __DIR__.'/public/index.php'])
    ->notPath('reference.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha', 'imports_order' => ['class', 'function', 'const']],
        'phpdoc_to_comment' => false, // keeps "@var" hints on local variables for PHPStan
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache');
