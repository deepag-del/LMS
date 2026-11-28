<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may do what, in one place. Each area lists the roles that may VIEW
 * everything and the roles that may MANAGE (add / edit / delete) it.
 * 'admin' always passes. Staff-level self-service (own leave, own claims,
 * own tasks, own attendance) is handled by each resource's "own" rules.
 */
class Access
{
    public const AREAS = [
        'hr' => ['view' => ['manager', 'hr'], 'manage' => ['hr']],
        'finance' => ['view' => ['manager', 'finance'], 'manage' => ['finance']],
        'office' => ['view' => ['manager', 'office', 'hr'], 'manage' => ['office']],
        'approve_leave' => ['view' => ['manager', 'hr'], 'manage' => ['manager', 'hr']],
        'approve_expense' => ['view' => ['manager', 'finance'], 'manage' => ['manager', 'finance']],
        'pay' => ['view' => ['finance'], 'manage' => ['finance']],
        'tasks_all' => ['view' => ['manager'], 'manage' => ['manager']],
        'assign' => ['view' => ['manager', 'hr', 'finance', 'office'], 'manage' => ['manager', 'hr', 'finance', 'office']],
        'notices' => ['view' => ['manager', 'hr', 'finance', 'office', 'staff'], 'manage' => ['manager', 'hr']],
        'setup' => ['view' => ['hr'], 'manage' => ['hr']],
        'users' => ['view' => [], 'manage' => []],
    ];

    public static function can(?User $u, string $area, string $level = 'view'): bool
    {
        if (! $u || ! $u->active) {
            return false;
        }
        if ($u->role === 'admin') {
            return true;
        }
        $rules = self::AREAS[$area] ?? null;
        if (! $rules) {
            return false;
        }
        $roles = $level === 'manage' ? $rules['manage'] : array_unique([...$rules['view'], ...$rules['manage']]);

        return in_array($u->role, $roles, true);
    }
}
