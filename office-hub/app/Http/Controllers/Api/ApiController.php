<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ResourceController as R;
use App\Models\User;
use App\Support\Dashboard;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * JSON API for the mobile app (and any future integration).
 * Auth: POST /api/login → Bearer token (Sanctum). Same permissions as the web screens.
 */
class ApiController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'device' => 'nullable|string|max:60']);
        $u = User::where('email', $data['email'])->where('active', true)->first();
        if (! $u || ! Hash::check($data['password'], $u->password)) {
            return response()->json(['message' => 'Email or password is not correct.'], 422);
        }
        $token = $u->createToken($data['device'] ?? 'mobile', ['*'], now()->addDays(30))->plainTextToken;

        return ['token' => $token, 'user' => $this->me($u)];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return ['ok' => true];
    }

    public function user(Request $request)
    {
        return $this->me($request->user());
    }

    public function dashboard(Request $request)
    {
        return Dashboard::for($request->user());
    }

    public function punch(Request $request, string $dir)
    {
        $r = AttendanceController::punch($request->user(), $dir);

        return response()->json($r, $r['ok'] ? 200 : 422);
    }

    public function index(Request $request, string $slug)
    {
        $d = R::def($slug);
        $u = $request->user();
        $q = R::applyFilters(R::query($u, $d), $d, $request->only(array_keys($d['filters'] ?? [])), $request->query('q'));
        $page = $q->paginate(min($request->integer('per_page', 25), 100));

        return [
            'module' => $this->meta($u, $d),
            'data' => collect($page->items())->map(fn ($row) => $this->row($u, $d, $row))->all(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ];
    }

    public function show(Request $request, string $slug, int $id)
    {
        $d = R::def($slug);
        $u = $request->user();

        return $this->row($u, $d, R::query($u, $d)->findOrFail($id), true);
    }

    public function store(Request $request, string $slug)
    {
        $d = R::def($slug);
        $u = $request->user();
        abort_unless(R::canEnter($u, $d) && R::canCreate($u, $d), 403);
        if ($why = isset($d['guard']) ? $d['guard']($u) : null) {
            return response()->json(['message' => $why], 422);
        }
        $data = $this->clean($request->validate(R::rules($u, $d, null)), $u, $d);
        $data = array_merge($data, isset($d['defaults']) ? array_filter($d['defaults']($u), fn ($v) => $v !== null) : []);
        $data = isset($d['saving']) ? $d['saving']($data, null, $u) : $data;

        return response()->json($this->row($u, $d, $d['model']::create($data)->fresh($d['with'] ?? []), true), 201);
    }

    public function update(Request $request, string $slug, int $id)
    {
        $d = R::def($slug);
        $u = $request->user();
        $row = R::query($u, $d)->findOrFail($id);
        abort_unless(R::canEditRow($u, $d, $row), 403);
        if ($slug === 'users') {
            return response()->json(['message' => 'Manage users from the web screen.'], 422);
        }
        $data = $this->clean($request->validate(R::rules($u, $d, $row)), $u, $d);
        $data = isset($d['saving']) ? $d['saving']($data, $row, $u) : $data;
        $row->update($data);

        return $this->row($u, $d, $row->fresh($d['with'] ?? []), true);
    }

    public function destroy(Request $request, string $slug, int $id)
    {
        $d = R::def($slug);
        $u = $request->user();
        $row = R::query($u, $d)->findOrFail($id);
        abort_unless(R::canEditRow($u, $d, $row) && ! ($slug === 'users' && $row->id === $u->id), 403);
        $row->delete();

        return ['ok' => true];
    }

    public function act(Request $request, string $slug, int $id, string $action)
    {
        $d = R::def($slug);
        $u = $request->user();
        $row = R::query($u, $d)->findOrFail($id);
        $a = $d['actions'][$action] ?? abort(404);
        abort_unless($a['can']($row, $u), 403);
        $msg = $a['run']($row, $u);

        return ['ok' => true, 'message' => is_string($msg) ? $msg : 'Done.', 'row' => $this->row($u, $d, $row->fresh($d['with'] ?? []))];
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function me(User $u): array
    {
        $modules = [];
        foreach (\App\Support\Resources::all() as $slug => $d) {
            $d['slug'] = $slug;
            if (R::canEnter($u, $d)) {
                $modules[] = $this->meta($u, $d);
            }
        }

        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
            'employee_id' => $u->employee?->id, 'modules' => $modules];
    }

    private function meta(User $u, array $d): array
    {
        return [
            'slug' => $d['slug'], 'title' => $d['title'], 'group' => $d['group'],
            'can_create' => R::canCreate($u, $d), 'sees_all' => R::viewAll($u, $d),
            'columns' => array_map(fn ($c) => ['key' => $c[0], 'label' => $c[1], 'format' => $c[2] ?? null], $d['columns']),
            'fields' => collect(R::fields($u, $d))->map(fn ($f, $name) => [
                'name' => $name, 'label' => $f['label'], 'type' => $f['type'] ?? 'text',
                'options' => ($f['type'] ?? '') === 'select' ? R::options($f) : null,
                'required' => str_contains(is_array($f['rules'] ?? '') ? implode('|', array_filter($f['rules'], 'is_string')) : ($f['create_rules'] ?? $f['rules'] ?? ''), 'required'),
            ])->values()->all(),
            'filters' => collect($d['filters'] ?? [])->map(fn ($f, $k) => ['key' => $k, 'label' => $f['label'], 'options' => R::options($f)])->values()->all(),
        ];
    }

    private function row(User $u, array $d, Model $row, bool $full = false): array
    {
        $out = ['id' => $row->id];
        foreach ($d['columns'] as $c) {
            $out['display'][$c[0]] = Format::plain($row, $c, $d);
        }
        if ($full) {
            foreach (R::fields($u, $d) as $name => $f) {
                if (($f['type'] ?? '') === 'password') {
                    continue;
                }
                $v = $row->{$name};
                $out['fields'][$name] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
            }
            $out['actions'] = collect(R::actionsFor($u, $d, $row))->map(fn ($a, $k) => ['name' => $k, 'label' => $a['label']])->values()->all();
            $out['can_edit'] = R::canEditRow($u, $d, $row);
        }

        return $out;
    }

    private function clean(array $data, User $u, array $d): array
    {
        foreach (R::fields($u, $d) as $name => $f) {
            if (($f['type'] ?? '') === 'password' && empty($data[$name])) {
                unset($data[$name]);
            }
        }

        return $data;
    }
}
