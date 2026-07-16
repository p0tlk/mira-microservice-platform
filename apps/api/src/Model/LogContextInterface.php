<?php

/**
 * Log context contract.
 *
 * @category Model
 *
 * @author  P0tlk
 * @license MIT License
 *
 * @see https://github.com/p0tlk
 */

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

interface LogContextInterface extends ResetInterface
{
    /** @param array<string, mixed> $context */
    public function replace(array $context): void;

    public function setMessageId(Uuid $id): void;

    public function getMessageId(): Uuid;

    public function setDurationSeconds(float $seconds): void;

    public function getDurationSeconds(): float;

    /** @param array<string, mixed> $context */
    public function add(array $context): void;

    /** @return array<string, mixed> */
    public function all(): array;
}
