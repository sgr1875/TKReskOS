<?php

namespace Modules\Indent\Support;

use Illuminate\Validation\ValidationException;

/**
 * The indent approval chain. Saved in Settings > Indent; falls back to the module config default.
 * Level numbers are the position in the chain, starting at 1.
 */
class ApprovalChain
{
    public const SETTING_KEY = 'indent_approval_levels';

    public const MAX_LEVELS = 5;

    /**
     * @return list<array{name: string, permission: string}>
     */
    public static function levels(): array
    {
        $saved = setting(self::SETTING_KEY, null);

        if (is_array($saved) && $saved !== []) {
            return array_values($saved);
        }

        return array_values(config('indent.approval_levels', []));
    }

    /**
     * @return array{name: string, permission: string}|null
     */
    public static function level(int $number): ?array
    {
        return self::levels()[$number - 1] ?? null;
    }

    public static function count(): int
    {
        return count(self::levels());
    }

    /**
     * Permissions an admin may assign to a level: the approval groups declared in the module config.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function catalog(): array
    {
        $options = [];

        foreach (array_keys(config('indent.permissions', [])) as $group) {
            if (! str_starts_with($group, 'indent_approval_')) {
                continue;
            }

            $options[] = [
                'value' => 'admin.'.$group.'.approve',
                'label' => 'Approve: '.str($group)->after('indent_approval_')->replace('_', ' ')->title(),
            ];
        }

        return $options;
    }

    /**
     * Every indent permission declared in the module config, with its key, for display in Settings > Indent.
     *
     * @return list<array{key: string, group: string, action: string}>
     */
    public static function permissionList(): array
    {
        $rows = [];

        foreach (config('indent.permissions', []) as $group => $actions) {
            foreach ((array) $actions as $action) {
                $value = $action instanceof \BackedEnum ? $action->value : (string) $action;
                $rows[] = ['key' => 'admin.'.$group.'.'.$value, 'group' => $group, 'action' => $value];
            }
        }

        return $rows;
    }

    /**
     * Check and normalise a chain from the Settings form.
     *
     * @param  array<int, array{name?: mixed, permission?: mixed}>  $levels
     * @return list<array{name: string, permission: string}>
     */
    public static function validate(array $levels): array
    {
        $allowed = array_column(self::catalog(), 'value');
        $clean = [];
        $seen = [];

        if ($levels === []) {
            throw ValidationException::withMessages(['approval_levels' => 'Add at least one approval level.']);
        }

        if (count($levels) > self::MAX_LEVELS) {
            throw ValidationException::withMessages(['approval_levels' => 'An indent can have at most '.self::MAX_LEVELS.' approval levels.']);
        }

        foreach (array_values($levels) as $index => $level) {
            $name = trim((string) ($level['name'] ?? ''));
            $permission = (string) ($level['permission'] ?? '');

            if ($name === '' || mb_strlen($name) > 100) {
                throw ValidationException::withMessages(["approval_levels.{$index}.name" => 'Each level needs a name of up to 100 characters.']);
            }

            if (! in_array($permission, $allowed, true)) {
                throw ValidationException::withMessages(["approval_levels.{$index}.permission" => 'Choose a permission from the list.']);
            }

            if (in_array($permission, $seen, true)) {
                throw ValidationException::withMessages(["approval_levels.{$index}.permission" => 'The same permission cannot approve twice in one chain.']);
            }

            $seen[] = $permission;
            $clean[] = ['name' => $name, 'permission' => $permission];
        }

        return $clean;
    }
}
