<?php

namespace Registry;

/**
 * Escaping, formatting and small statistical helpers used by the views.
 */
final class Support
{
    /** Escape for HTML text/attribute context. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * URL for a file in public/assets, versioned by its modification time so
     * browsers and the Cloudflare edge fetch it fresh whenever it changes.
     */
    public static function asset(string $file): string
    {
        $path = __DIR__ . '/../public/assets/' . $file;
        $version = is_file($path) ? filemtime($path) : 0;

        return 'assets/' . $file . '?v=' . $version;
    }

    /** Build an internal URL: url('patients', ['action' => 'edit', 'id' => 3]). */
    public static function url(string $page, array $params = []): string
    {
        return 'index.php?' . http_build_query(['page' => $page] + $params);
    }

    /** Render a value, or an em dash when it is empty. */
    public static function show(mixed $value, string $empty = '—'): string
    {
        $value = is_string($value) ? trim($value) : $value;

        return ($value === null || $value === '') ? $empty : self::e($value);
    }

    public static function date(?string $date, string $empty = '—'): string
    {
        if (!$date) {
            return $empty;
        }
        $ts = strtotime($date);

        return $ts === false ? self::e($date) : date('d M Y', $ts);
    }

    /**
     * Whole days from $from to $to. Null when either date is missing or unparseable,
     * so callers can distinguish "not applicable" from "zero days".
     */
    public static function daysBetween(?string $from, ?string $to): ?int
    {
        if (!$from || !$to) {
            return null;
        }

        $a = strtotime($from);
        $b = strtotime($to);
        if ($a === false || $b === false) {
            return null;
        }

        return (int) floor(($b - $a) / 86400);
    }

    /** @param array<int, int|float> $values */
    public static function median(array $values): ?float
    {
        $values = array_values(array_filter($values, static fn ($v) => $v !== null));
        if ($values === []) {
            return null;
        }

        sort($values);
        $count = count($values);
        $mid   = intdiv($count, 2);

        return $count % 2 === 1
            ? (float) $values[$mid]
            : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /** Percentage of $part out of $total, guarding against division by zero. */
    public static function percent(int|float $part, int|float $total, int $decimals = 0): ?float
    {
        if ($total <= 0) {
            return null;
        }

        return round(($part / $total) * 100, $decimals);
    }

    /** Clamp a bar width to a sane 0–100 range. */
    public static function barWidth(?float $percent): float
    {
        return max(0.0, min(100.0, (float) ($percent ?? 0)));
    }

    /**
     * Compare a measured interval against its target and return a badge class.
     * Lower is better for all care-pathway intervals.
     */
    public static function intervalBadge(?float $actual, float $target): string
    {
        if ($actual === null) {
            return 'badge';
        }
        if ($actual <= $target) {
            return 'badge green';
        }
        if ($actual <= $target * 1.2) {
            return 'badge orange';
        }

        return 'badge red';
    }

    /** Body-mass index from weight (kg) and height (cm), or null if either is missing. */
    public static function bmi(mixed $weightKg, mixed $heightCm): ?float
    {
        $w = self::floatOrNull($weightKg);
        $h = self::floatOrNull($heightCm);
        if ($w === null || $h === null || $h <= 0) {
            return null;
        }

        return round($w / (($h / 100) ** 2), 1);
    }

    /** Badge colour class for a patient's care status. */
    public static function statusColour(?string $status): string
    {
        return match ($status) {
            'Surveillance'                    => 'green',
            'MDT pending'                     => 'orange',
            'Awaiting biopsy'                 => 'yellow',
            'Surgery planned', 'Treatment due' => 'teal',
            'Adjuvant therapy'                => 'blue',
            'Recurrence', 'Deceased'          => 'red',
            'Palliative'                      => 'purple',
            default                           => '',
        };
    }

    /** Split a comma-separated database column into a trimmed list. */
    public static function fromCsv(?string $value): array
    {
        if (!$value) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    }

    /** @param array<int, string> $values */
    public static function toCsv(array $values): string
    {
        return implode(', ', array_filter(array_map('trim', $values), 'strlen'));
    }

    /** Normalise an empty form field to NULL so dates and numbers stay clean. */
    public static function nullIfBlank(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return ($value === '' || $value === null) ? null : $value;
    }

    public static function intOrNull(mixed $value): ?int
    {
        $value = self::nullIfBlank($value);

        return $value === null ? null : (int) $value;
    }

    public static function floatOrNull(mixed $value): ?float
    {
        $value = self::nullIfBlank($value);

        return $value === null ? null : (float) $value;
    }

    /** Accept only a valid YYYY-MM-DD date; anything else becomes NULL. */
    public static function dateOrNull(mixed $value): ?string
    {
        $value = self::nullIfBlank($value);
        if ($value === null) {
            return null;
        }

        $parts = date_parse_from_format('Y-m-d', (string) $value);
        if ($parts['error_count'] > 0 || $parts['warning_count'] > 0) {
            return null;
        }

        return checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])
            ? (string) $value
            : null;
    }
}
