<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->exclude([
        'public/bundles',
        'tests/_output',
        'tests/_support/_generated',
        'var',
        'vendor',
    ])
    ->notPath([
        'config/reference.php',
    ])
    ->in(__DIR__);

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,

        /*
         * Override @Symfony.
         *
         * true  = use "use DateTimeImmutable;"
         * false = use "\DateTimeImmutable" inline
         * null  = do not modify functions/constants
         */
        'global_namespace_import' => [
            'import_classes' => true,
            'import_functions' => null,
            'import_constants' => null,
        ],

        /*
         * Import fully qualified class references where possible.
         */
        'fully_qualified_strict_types' => [
            'import_symbols' => true,
        ],

        'array_syntax' => [
            'syntax' => 'short',
        ],

        'binary_operator_spaces' => [
            'default' => 'single_space',
        ],

        'blank_line_before_statement' => [
            'statements' => [
                'return',
                'throw',
                'try',
            ],
        ],

        'method_chaining_indentation' => true,

        'no_unused_imports' => true,

        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
            'imports_order' => [
                'class',
                'function',
                'const',
            ],
        ],

        'method_argument_space' => [
            'on_multiline' => 'ensure_fully_multiline',
        ],

        'multiline_whitespace_before_semicolons' => [
            'strategy' => 'no_multi_line',
        ],
    ])
    ->setFinder($finder)
    ->setUsingCache(true)
    ->setRiskyAllowed(true);
