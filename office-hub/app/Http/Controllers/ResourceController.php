<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\Resources;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generic list / detail / form / action screens for every module in
 * App\Support\Resources. Permission checks live here, once.
 */
class ResourceController extends Controller
{
    // ── permission helpers (also used by views and the API) ──────────

    public static function def(string $slug): array
    {
        $d = Resources::get($slug);
        abort_unless($d, 404);

        return $d + ['slug' => $slug];
    }

    public static function viewAll(?User $u, array $d): bool
    {
        return Access::can($u, $d['area']);
    }

    public static function canManage(?User $u, array $d): bool
    {
        foreach ($d['manage_area'] ?? [$d['area']] as $area) {
            if (Access::can($u, $area, 'manage')) {
                return true;
            }
        }

        return false;
    }

    public static function canEnter(?User $u, array $d): bool
    {
        return $u && $u->active && (self::viewAll($u, $d) || isset($d['self']));
    }

    public static function canCreate(?User $u, array $d): bool
    {
        return self::canManage($u, $d) || ($d['self']['create'] ?? false);
    }

    public static function canEditRow(?User $u, array $d, Model $row): bool
    {
        if (self::canManage($u, $d)) {
            return true;
        }
        $own = $d['self']['own'] ?? null;

        return $own ? (bool) $own($row, $u) : false;
    }

    /** Rows this user may see. */
    public static function query(User $u, array $d): Builder
    {
        abort_unless(self::canEnter($u, $d), 403);
        $q = $d['model']::query()->with($d['with'] ?? []);
        if (! self::viewAll($u, $d)) {
            $q = $d['self']['scope']($q, $u);
        }

        return $q;
    }

    public static function fields(User $u, array $d): array
    {
        // 'only' => 'area' or 'area:manage'
        return array_filter($d['fields'], fn ($f) => empty($f['only']) || Access::can($u, ...explode(':', $f['only'])));
    }

    public static function actionsFor(User $u, array $d, Model $row): array
    {
        return array_filter($d['actions'] ?? [], fn ($a) => $a['can']($row, $u));
    }

    public static function options(array $spec): array
    {
        $o = $spec['options'] ?? [];

        return is_callable($o) ? $o() : $o;
    }

    public static function applyFilters(Builder $q, array $d, array $filters, ?string $search): Builder
    {
        foreach ($d['filters'] ?? [] as $key => $f) {
            $v = $filters[$key] ?? null;
            if ($v === null || $v === '' || ! array_key_exists($v, self::options($f))) {
                continue;
            }
            isset($f['apply']) ? $f['apply']($q, $v) : $q->where($key, $v);
        }
        if ($search = trim((string) $search)) {
            $q->where(function ($w) use ($d, $search) {
                foreach ($d['search'] ?? [] as $col) {
                    if (str_contains($col, '.')) {
                        [$rel, $c] = explode('.', $col, 2);
                        $w->orWhereHas($rel, fn ($r) => $r->where($c, 'like', "%{$search}%"));
                    } else {
                        $w->orWhere($col, 'like', "%{$search}%");
                    }
                }
            });
        }
        [$col, $dir] = $d['order'] ?? ['id', 'desc'];

        return $q->orderBy($col, $dir)->orderByDesc('id');
    }

    // ── screens ──────────────────────────────────────────────────────

    public function index(Request $request, string $slug)
    {
        $d = self::def($slug);
        $u = $request->user();
        $filters = $request->query() ? $request->only(array_keys($d['filters'] ?? [])) : ($d['default_filters'] ?? []);
        $q = self::applyFilters(self::query($u, $d), $d, $filters, $request->query('q'));

        if ($request->query('export') === 'csv') {
            return $this->csv($d, $q);
        }

        return view('resource.index', [
            'd' => $d, 'rows' => $q->paginate(25)->withQueryString(), 'filters' => $filters,
            'canCreate' => self::canCreate($u, $d), 'viewAll' => self::viewAll($u, $d),
        ]);
    }

    public function show(Request $request, string $slug, int $id)
    {
        $d = self::def($slug);
        $u = $request->user();
        $row = self::query($u, $d)->findOrFail($id);

        return view('resource.show', [
            'd' => $d, 'row' => $row, 'fields' => self::fields($u, $d),
            'actions' => self::actionsFor($u, $d, $row), 'canEdit' => self::canEditRow($u, $d, $row),
        ]);
    }

    public function create(Request $request, string $slug)
    {
        $d = self::def($slug);
        $u = $request->user();
        abort_unless(self::canEnter($u, $d) && self::canCreate($u, $d), 403);
        if ($why = isset($d['guard']) ? $d['guard']($u) : null) {
            return redirect()->route('m.index', $slug)->with('error', $why);
        }
        $row = new $d['model'];
        $row->forceFill($request->only(array_keys(self::fields($u, $d)))); // ?field=value prefills

        return view('resource.form', ['d' => $d, 'row' => $row, 'fields' => self::fields($u, $d)]);
    }

    public function store(Request $request, string $slug)
    {
        $d = self::def($slug);
        $u = $request->user();
        abort_unless(self::canEnter($u, $d) && self::canCreate($u, $d), 403);
        if ($why = isset($d['guard']) ? $d['guard']($u) : null) {
            return redirect()->route('m.index', $slug)->with('error', $why);
        }
        $data = $this->validated($request, $u, $d, null);
        $data = array_merge($data, isset($d['defaults']) ? array_filter($d['defaults']($u), fn ($v) => $v !== null) : []);
        $data = isset($d['saving']) ? $d['saving']($data, null, $u) : $data;
        $row = $d['model']::create($data);

        return redirect()->route('m.show', [$slug, $row->id])->with('ok', $d['singular'].' saved.');
    }

    public function edit(Request $request, string $slug, int $id)
    {
        $d = self::def($slug);
        $u = $request->user();
        $row = self::query($u, $d)->findOrFail($id);
        abort_unless(self::canEditRow($u, $d, $row), 403);

        return view('resource.form', ['d' => $d, 'row' => $row, 'fields' => self::fields($u, $d)]);
    }

    public function update(Request $request, string $slug, int $id)
    {
        $d = self::def($slug);
        $u = $request->user();
        $row = self::query($u, $d)->findOrFail($id);
        abort_unless(self::canEditRow($u, $d, $row), 403);
        $data = $this->validated($request, $u, $d, $row);
        if ($slug === 'users' && $row->id === $u->id && (($data['role'] ?? 'admin') !== 'admin' || empty($data['active']))) {
            return back()->withInput()->with('error', 'You cannot remove your own admin role or disable your own sign-in.');
        }
        $data = isset($d['saving']) ? $d['saving']($data, $row, $u) : $data;
        $row->update($data);

        return redirect()->route('m.show', [$slug, $row->id])->with('ok', 'Changes saved.');
    }

    public function destroy(Request $request, string $slug, int $id)
    {
        $d = self::def($slug);
        $u = $request->user();
        $row = self::query($u, $d)->findOrFail($id);
        abort_unless(self::canEditRow($u, $d, $row), 403);
        if ($slug === 'users' && $row->id === $u->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        $row->delete();

        return redirect()->route('m.index', $slug)->with('ok', $d['singular'].' deleted.');
    }

    public function act(Request $request, string $slug, int $id, string $action)
    {
        $d = self::def($slug);
        $u = $request->user();
        $row = self::query($u, $d)->findOrFail($id);
        $a = $d['actions'][$action] ?? abort(404);
        abort_unless($a['can']($row, $u), 403);
        $msg = $a['run']($row, $u);

        return back()->with('ok', is_string($msg) ? $msg : 'Done.');
    }

    // ── internals ────────────────────────────────────────────────────

    public static function rules(User $u, array $d, ?Model $row): array
    {
        $rules = [];
        foreach (self::fields($u, $d) as $name => $f) {
            $r = (! $row && isset($f['create_rules'])) ? $f['create_rules'] : ($f['rules'] ?? 'nullable');
            $r = is_array($r) ? $r : explode('|', $r);
            $r = array_map(fn ($x) => is_string($x) ? str_replace('{id}', $row?->id ?? 'NULL', $x) : $x, $r);
            if (($f['type'] ?? '') === 'select') {
                $r[] = 'in:'.implode(',', array_map('strval', array_keys(self::options($f))));
            }
            $rules[$name] = $r;
        }

        return $rules;
    }

    private function validated(Request $request, User $u, array $d, ?Model $row): array
    {
        $data = $request->validate(self::rules($u, $d, $row));
        foreach (self::fields($u, $d) as $name => $f) {
            if (($f['type'] ?? '') === 'password' && empty($data[$name])) {
                unset($data[$name]);
            } elseif (array_key_exists($name, $data) && $data[$name] === '') {
                $data[$name] = null;
            }
        }

        return $data;
    }

    private function csv(array $d, Builder $q): StreamedResponse
    {
        $name = $d['slug'].'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($d, $q) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_map(fn ($c) => $c[1], $d['columns']));
            $q->chunk(500, function ($rows) use ($out, $d) {
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($c) => preg_replace('/^([=+\-@\t\r])/', "'$1", Format::plain($row, $c, $d)), $d['columns']));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
