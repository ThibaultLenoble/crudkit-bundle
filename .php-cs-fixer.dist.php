<?php

declare(strict_types=1);

$finder = new PhpCsFixer\Finder()
    ->in([__DIR__ . '/src', __DIR__ . '/config', __DIR__ . '/tests'])
    ->notPath('App/config/reference.php')
    ->append([__DIR__ . '/tests/console', __FILE__, __DIR__ . '/rector.php']);

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        '@PHP8x5Migration' => true,
        '@PHPUnit10x0Migration:risky' => true,
        // PSR-12, as checked by PHPCS: `new class ($arg)`
        'class_definition' => ['space_before_parenthesis' => true],
        'concat_space' => ['spacing' => 'one'],
        'declare_strict_types' => true,
        'strict_comparison' => true,
        'strict_param' => true,
        'global_namespace_import' => ['import_classes' => false, 'import_constants' => false, 'import_functions' => false],
        'native_function_invocation' => ['include' => ['@compiler_optimized'], 'scope' => 'namespaced', 'strict' => true],
        'ordered_imports' => ['sort_algorithm' => 'alpha', 'imports_order' => ['class', 'function', 'const']],
        'phpdoc_to_comment' => false,
        'single_line_throw' => false,
        'trailing_comma_in_multiline' => ['elements' => ['arguments', 'arrays', 'match', 'parameters']],
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/var/.php-cs-fixer.cache');
