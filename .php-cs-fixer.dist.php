<?php

declare(strict_types=1);

$files = PhpCsFixer\Finder::create()
    ->in(__DIR__)
    ->exclude('templates')
    ->append([__DIR__ . '/bin/console']);

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => true,
        'single_line_empty_body' => false,
        'braces_position' => ['anonymous_classes_opening_brace' => 'same_line', 'allow_single_line_empty_anonymous_classes' => false],
    ])
    ->setFinder($files);
