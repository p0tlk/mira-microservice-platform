<?php

declare(strict_types=1);

$paths = array_filter([
    __DIR__ . '/src',
    __DIR__ . '/config',
    __DIR__ . '/migrations',
    __DIR__ . '/tests',
    __DIR__ . '/bin',
], static fn (string $path): bool => is_dir($path));

$finder = PhpCsFixer\Finder::create()
    ->files()
    ->name('*.php')
    ->name('console')
    ->in($paths)
    ->exclude([
        '_output',
        '_support/_generated',
    ])
    ->notPath([
        'reference.php',
    ])
;

return new PhpCsFixer\Config()
    ->setRiskyAllowed(false)
    ->setUsingCache(true)
    ->setCacheFile(__DIR__ . '/var/cache/.php-cs-fixer.cache')
    ->setRules([
        '@Symfony' => true,
        '@PHP8x4Migration' => true,

        'array_syntax' => [
            'syntax' => 'short',
        ],

        'global_namespace_import' => [
            'import_classes' => true,
            'import_functions' => null,
            'import_constants' => null,
        ],

        'fully_qualified_strict_types' => [
            'import_symbols' => true,
        ],

        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
            'imports_order' => [
                'class',
                'function',
                'const',
            ],
        ],

        'no_unused_imports' => true,

        'binary_operator_spaces' => [
            'default' => 'single_space',
            'operators' => [
                '=>' => 'align_single_space_minimal',
            ],
        ],

        'concat_space' => [
            'spacing' => 'one',
        ],

        'blank_line_before_statement' => [
            'statements' => [
                'return',
                'throw',
                'try',
            ],
        ],

        'method_chaining_indentation' => true,

        'method_argument_space' => [
            'on_multiline' => 'ensure_fully_multiline',
        ],

        'multiline_whitespace_before_semicolons' => [
            'strategy' => 'no_multi_line',
        ],

        'types_spaces' => [
            'space' => 'single',
        ],

        'single_line_throw' => false,

        'trailing_comma_in_multiline' => [
            'elements' => [
                'array_destructuring',
                'arrays',
                'arguments',
                'parameters',
                'match',
            ],
        ],

        'phpdoc_align' => [
            'align' => 'left',
        ],

        'phpdoc_to_comment' => false,

        'yoda_style' => false,
    ])
    ->setFinder($finder)
    ;
