<?php

namespace App\Support;

/**
 * One discount per sale / invoice: a fixed MVR amount or a percentage of the subtotal.
 *
 * GST rule: the discount lowers the taxable value. It is shared across all lines in
 * proportion to their value, so GST = 8% x GST-able amount x (1 - discount / subtotal).
 */
class Discount
{
    public const TYPE_AMOUNT = 'amount';
    public const TYPE_PERCENT = 'percent';
    public const TYPES = [self::TYPE_AMOUNT, self::TYPE_PERCENT];

    public const GST_RATE = 0.08;

    /**
     * The discount in MVR, never more than the subtotal and never negative.
     */
    public static function amount(?string $type, $value, float $subtotal): float
    {
        $value = (float) $value;
        if ($value <= 0 || $subtotal <= 0 || !in_array($type, self::TYPES, true)) {
            return 0.0;
        }

        $amount = $type === self::TYPE_PERCENT
            ? $subtotal * min($value, 100) / 100
            : $value;

        return round(min($amount, $subtotal), 2);
    }

    /**
     * GST after the discount is shared across the lines.
     */
    public static function gst(float $gstBase, float $discount, float $subtotal): float
    {
        if ($gstBase <= 0) {
            return 0.0;
        }

        $share = ($discount > 0 && $subtotal > 0) ? (1 - $discount / $subtotal) : 1;

        return round(max(0, $gstBase * $share) * self::GST_RATE, 2);
    }

    /**
     * Label for invoices, e.g. "Discount (10%)" or "Discount".
     */
    public static function label(?string $type, $value): string
    {
        if ($type === self::TYPE_PERCENT && (float) $value > 0) {
            $pct = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

            return "Discount ({$pct}%)";
        }

        return 'Discount';
    }
}
