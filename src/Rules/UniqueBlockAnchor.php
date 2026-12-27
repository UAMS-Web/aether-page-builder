<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use UAMSWeb\Aether\PageBuilder\BlockAnchor;

/**
 * Refuses, on save, a block anchor that gives no usable id or that another block of the same field already uses.
 *
 * Anchors are compared as the ids they become, so `Visiting Hours` and `visiting-hours` are the same one.
 * A block that is turned off is not on the page, so its anchor is free for another block
 * and is not compared until the block is turned on.
 */
final class UniqueBlockAnchor implements DataAwareRule, ValidationRule
{
    /**
     * All of the data under validation.
     *
     * @var array<array-key, mixed>
     */
    private array $data = [];

    /**
     * Take the data under validation, which holds the other blocks.
     *
     * @param  array<array-key, mixed>  $data  All of the data under validation.
     * @return static This rule.
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Fail an anchor that is unusable or taken.
     *
     * @param  string  $attribute  The field's path, such as `page_builder.2.block_anchor`.
     * @param  mixed  $value  The anchor as typed.
     * @param  Closure  $fail  Reports the message.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $id = BlockAnchor::id($value);

        // Refuse text that gives no usable id, and an id another block has
        if ($id === null) {
            $fail('This anchor cannot be used: it must start with a letter and must not start with "'.BlockAnchor::AUTOMATIC_PREFIX.'".');
        } elseif ($this->isTaken($id, $attribute)) {
            $fail("The anchor \"{$id}\" is already used by another block on this page. Each anchor can be used once.");
        }
    }

    /**
     * Whether another block on the page already uses an id.
     *
     * @param  string  $id  The id the anchor gives.
     * @param  string  $attribute  The field's path, such as `page_builder.2.block_anchor`.
     * @return bool True when the id is another block's, or the one that block's heading takes from it.
     */
    private function isTaken(string $id, string $attribute): bool
    {
        // Split the path into the page builder field and this block's position
        $row = Str::beforeLast($attribute, '.');
        $position = Str::afterLast($row, '.');
        $blocks = Arr::get($this->data, Str::beforeLast($row, '.'));
        $blocks = is_array($blocks) ? $blocks : [];

        // Leave a block that is not on the page alone, so another block can take its anchor
        if ($this->isTurnedOff($blocks[$position] ?? null)) {
            return false;
        }

        foreach ($blocks as $key => $block) {
            // Skip this block, and a block that is not on the page
            if ((string) $key === $position || ! is_array($block) || $this->isTurnedOff($block)) {
                continue;
            }

            // Compare with the other block's id, and the id its heading takes from it
            $other = BlockAnchor::id($block[BlockAnchor::FIELD] ?? null);
            if ($other !== null && in_array($id, [$other, "{$other}-title"], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an editor turned a block off.
     *
     * @param  mixed  $block  The block's values.
     * @return bool True only when the block says so; a block with no `enabled` value is on.
     */
    private function isTurnedOff(mixed $block): bool
    {
        return is_array($block) && ($block['enabled'] ?? true) === false;
    }
}
