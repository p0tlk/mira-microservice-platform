# PHP Comment And PHPDoc Cleanup Workflow

Use this workflow when reviewing comments in a Symfony/PHP project. The goal is not to remove documentation; the goal is to keep only documentation that helps a reader, IDE, static analyser, API generator, or future maintainer.

## Standard

Symfony's coding standards say to add PHPDoc blocks only when they add relevant information that does not duplicate the name, native type declaration, or local context.

For this project style, keep a top-of-file PHPDoc block when it gives a useful file/module summary and project metadata. Treat that as file documentation, not as a replacement for class or method contracts.

References:

- Symfony Coding Standards: <https://symfony.com/doc/current/contributing/code/standards.html>
- phpDocumentor DocBlocks: <https://docs.phpdoc.org/guide/guides/docblocks.html>
- PSR-12 Extended Coding Style: <https://www.php-fig.org/psr/psr-12/>

## Keep

Keep comments and PHPDoc when they add information the code does not already say:

- Top-of-file PHPDoc that describes the file/module purpose in one or two useful sentences.
- `@param`, `@return`, or `@var` with array shapes, generics, resources, callable signatures, or collection item types.
- `@throws` when the exception is part of the caller contract.
- OpenAPI, Doctrine, Symfony, validation, or serializer annotations/attributes and their meaningful property descriptions.
- Comments explaining why something is done, not what the next line does.
- Business rules, invariants, concurrency assumptions, retry/idempotency behavior, and non-obvious failure handling.
- Unit/metric/security notes where the meaning is not obvious from the method name.
- Temporary `TODO` comments only when they are concrete and tracked by an issue or clear next step.

Good examples:

```php
/**
 * Website response transformer.
 *
 * Convert Website entities to arrays suitable for API responses.
 *
 * @category DTO
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */
```

```php
/**
 * @return array{status: string, checks: array<string, string>}
 */
public function toArray(): array
```

```php
// Marking a failed relay is best-effort; the original dispatch failure is recorded by the caller.
```

## Remove

Remove comments that simply repeat the declaration or native types:

- Empty or copy-pasted top banners that do not describe the actual file.
- `Class Foo.`, `Enum Foo.`, `Interface Foo.` docblocks.
- Getter/setter comments like `Returns the report identifier.`
- Constructor comments like `Creates a report job message.`
- Enum case comments like `Indicates that a report job failed.` when the case is already `FAILED`.
- Metric comments like `Increment report created metric.` when the method is `reportCreated()`.
- Controller comments like `Returns process liveness.` when route, method, and response already say it.
- `@param string $uuid UUID` when native type and parameter name are enough.
- `@return void`.

Bad examples:

```php
/**
 * Class ReportController.
 */
final class ReportController
```

```php
/**
 * Returns the report identifier.
 */
public function getId(): Uuid
```

```php
/**
 * Indicates that a report job failed.
 */
case FAILED = 'failed';
```

## Scan Workflow

Start from a clean or intentionally understood worktree:

```bash
git status --short
```

Search for top-of-file metadata and review whether the summary is useful:

```bash
rg -n "@category|@author|@license|@see https://github.com" src
```

Search for declaration comments:

```bash
rg -n "^\s*\* (Class|Enum|Interface) [A-Za-z_][A-Za-z0-9_]*\." src
```

Search for obvious method comments:

```bash
rg -n "^\s*\* (Returns|Creates|Gets|Sets|Increment|Observe|Metric definition|Indicates that|Handles)" src
```

Search for useful docs before deleting anything:

```bash
rg -n "@param|@return|@throws|@var|array\{|list<|non-empty-string|callable\(|resource" src
```

The useful-doc scan is the guardrail: most of those comments should stay unless native types fully replace them.

## Edit Rules

Use small, reviewable batches:

1. Remove generated top banners.
1. Keep or rewrite meaningful top-of-file PHPDoc headers.
2. Remove empty/copy-pasted top banners that do not describe the file.
3. Remove `Class/Enum/Interface X` docblocks.
4. Remove enum case comments that restate case names.
5. Remove obvious getter/setter/constructor comments.
6. Fix duplicate PHPDoc blocks.
7. Keep PHPDoc tags that improve static analysis.
8. Review class-level comments manually; many are useful if they explain architecture or business purpose.

Avoid broad regex rewrites unless they are dry-run reviewed first. A safe cleanup changes comments only; it should not change executable code.

## Validation

Run the normal quality gates after the cleanup:

```bash
php -l path/to/changed-file.php
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
php vendor/bin/rector process --dry-run
php bin/console lint:container
php bin/console app:openapi:validate
php bin/phpunit
```

If the project uses Docker:

```bash
docker compose exec -T app php bin/console lint:container
docker compose exec -T app php bin/console app:openapi:validate
docker compose exec -T app php bin/phpunit
```

Also run:

```bash
git diff --check
git diff --stat
```

## Review Checklist

Before accepting the cleanup, confirm:

- No `src` PHP file was emptied or unexpectedly rewritten.
- Diff is mostly deleted comments, not changed behavior.
- Top-of-file PHPDoc headers, if used by the project, still describe the actual file.
- Array-shape and generic PHPDoc remained.
- OpenAPI docs still validate.
- Exception contracts still mention important thrown exceptions.
- Comments that explain idempotency, locking, retries, outbox, metrics, or failure handling stayed.
- `php-cs-fixer` output is either clean or only reports unrelated line-ending/style churn that you intentionally did not apply.

## Rule Of Thumb

Comments should answer one of these:

- Why is this needed?
- What contract can callers rely on?
- What shape does a dynamic value have?
- What external system or failure mode is involved?
- What business rule would be easy to miss?

If the comment only says the method/class/property name in a sentence, delete it.
