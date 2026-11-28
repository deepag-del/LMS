<?php

namespace App\Support;

use App\Http\Controllers\ResourceController as R;
use App\Models\User;

class Nav
{
    /** Sidebar groups the user may open. */
    public static function for(User $u): array
    {
        $groups = ['Home' => [['label' => 'Dashboard', 'icon' => 'home', 'route' => route('home'), 'active' => request()->routeIs('home')]]];
        $groups['HR'][] = ['label' => Access::can($u, 'hr') ? 'Attendance' : 'My attendance', 'icon' => 'clock',
            'route' => route('attendance'), 'active' => request()->routeIs('attendance*')];

        foreach (Resources::all() as $slug => $d) {
            $d['slug'] = $slug;
            if (! R::canEnter($u, $d)) {
                continue;
            }
            $label = R::viewAll($u, $d) ? $d['title'] : match ($slug) {
                'leave' => 'My leave', 'expenses' => 'My claims', 'tasks' => 'My tasks', default => $d['title'],
            };
            $groups[$d['group']][] = ['label' => $label, 'icon' => $d['icon'], 'route' => route('m.index', $slug),
                'active' => request()->is('m/'.$slug, 'm/'.$slug.'/*')];
        }

        return array_filter(array_merge(array_fill_keys(['Home', 'HR', 'Finance', 'Admin', 'Setup'], []), $groups));
    }
}
