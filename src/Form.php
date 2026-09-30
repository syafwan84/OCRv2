<?php

namespace Registry;

/**
 * Form control builders. Views call these instead of hand-writing inputs, so
 * escaping and the "selected/checked" logic live in exactly one place.
 */
final class Form
{
    public static function text(string $name, string $label, mixed $value = '', array $attrs = []): string
    {
        return self::wrap($label, self::input('text', $name, $value, $attrs), $name);
    }

    public static function date(string $name, string $label, mixed $value = '', array $attrs = []): string
    {
        return self::wrap($label, self::input('date', $name, $value, $attrs), $name);
    }

    public static function number(string $name, string $label, mixed $value = '', array $attrs = []): string
    {
        return self::wrap($label, self::input('number', $name, $value, $attrs), $name);
    }

    public static function password(string $name, string $label, array $attrs = []): string
    {
        return self::wrap($label, self::input('password', $name, '', $attrs), $name);
    }

    private static function input(string $type, string $name, mixed $value, array $attrs): string
    {
        return sprintf(
            '<input type="%s" id="%s" name="%s" value="%s" class="input"%s>',
            Support::e($type),
            Support::e($name),
            Support::e($name),
            Support::e($value),
            self::attrs($attrs)
        );
    }

    public static function textarea(string $name, string $label, mixed $value = '', array $attrs = []): string
    {
        $control = sprintf(
            '<textarea id="%s" name="%s" class="input" rows="3"%s>%s</textarea>',
            Support::e($name),
            Support::e($name),
            self::attrs($attrs),
            Support::e($value)
        );

        return self::wrap($label, $control, $name);
    }

    /**
     * @param array<int, string>|array<string, string> $options
     */
    public static function select(string $name, string $label, array $options, mixed $selected = '', array $attrs = []): string
    {
        $html = sprintf(
            '<select id="%s" name="%s" class="input"%s>',
            Support::e($name),
            Support::e($name),
            self::attrs($attrs)
        );

        $placeholder = $attrs['data-placeholder'] ?? '— Select —';
        if (empty($attrs['required'])) {
            $html .= '<option value="">' . Support::e($placeholder) . '</option>';
        }

        foreach ($options as $key => $text) {
            $value = is_int($key) ? $text : $key;
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                Support::e($value),
                (string) $value === (string) $selected ? ' selected' : '',
                Support::e($text)
            );
        }

        return self::wrap($label, $html . '</select>', $name);
    }

    /**
     * Multi-select rendered as toggle chips backed by real checkboxes.
     *
     * @param array<int, string> $options
     * @param array<int, string> $checked
     */
    public static function chips(string $name, array $options, array $checked, bool $disabled = false): string
    {
        $html = '<div class="chips">';

        foreach ($options as $option) {
            $isChecked = in_array($option, $checked, true);
            $html .= sprintf(
                '<label class="chip%s"><input type="checkbox" name="%s[]" value="%s"%s%s> %s</label>',
                $isChecked ? ' selected' : '',
                Support::e($name),
                Support::e($option),
                $isChecked ? ' checked' : '',
                $disabled ? ' disabled' : '',
                Support::e($option)
            );
        }

        return $html . '</div>';
    }

    /**
     * Attributes for a form whose record is already saved: its cards show the
     * values as text, with a pen button (for editors) to edit one card at a time.
     */
    public static function lockable(bool $saved): string
    {
        if (!$saved) {
            return '';
        }

        return ' data-lockable' . (Auth::canEdit() ? ' data-can-edit' : '');
    }

    /** A read-only field/value pair, matching the chips/field visual style. */
    public static function readonly(string $label, mixed $value): string
    {
        return sprintf(
            '<div class="field"><label>%s</label><div class="value">%s</div></div>',
            Support::e($label),
            Support::show($value)
        );
    }

    private static function wrap(string $label, string $control, string $name): string
    {
        return sprintf(
            '<div class="field"><label for="%s">%s</label>%s</div>',
            Support::e($name),
            Support::e($label),
            $control
        );
    }

    /** @param array<string, mixed> $attrs */
    private static function attrs(array $attrs): string
    {
        $out = '';

        foreach ($attrs as $key => $value) {
            if ($key === 'data-placeholder') {
                continue;
            }
            if (is_bool($value)) {
                $out .= $value ? ' ' . Support::e($key) : '';
                continue;
            }
            $out .= sprintf(' %s="%s"', Support::e($key), Support::e($value));
        }

        return $out;
    }
}
