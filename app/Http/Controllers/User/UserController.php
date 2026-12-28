<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    protected AuditController $auditController;

    public function __construct(AuditController $auditController)
    {
        $this->auditController = $auditController;
    }

    public function index(): View
    {
        return view('dashboard.management.users', [
            'users' => User::with('roles')->latest()->paginate(15),
            'userThemes' => DB::table('user_dashboard_preferences')->get(['user_id', 'settings'])->mapWithKeys(function ($preference) {
                $settings = json_decode($preference->settings ?? '{}', true) ?: [];
                return [$preference->user_id => ($settings['ui_theme'] ?? 'default')];
            }),
            'roles' => Role::orderBy('display_name')->get(),
            'themes' => ['default' => 'JANETA Default', 'naruto' => 'Naruto — Shinobi Edition'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
            ],
            'role_id' => ['required', 'exists:roles,id'],
            'ui_theme' => ['nullable', Rule::in(['default', 'naruto'])],
        ]);


        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $this->saveUiTheme($user, $data['ui_theme'] ?? 'default');
        $user->roles()->sync([$request->role_id]);
        $this->auditController->audit(
            $request,
            'user.created',
            'Pengguna dashboard ditambahkan.',
            $user
        );

        return back()->with(
            'success',
            'Pengguna dashboard berhasil ditambahkan.'
        );
    }

    public function update(
        Request $request,
        User $user
    ): RedirectResponse {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email,'.$user->id,
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
            ],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        if (
            ! array_key_exists('password', $data) ||
            $data['password'] === null ||
            $data['password'] === ''
        ) {
            unset($data['password']);
        }

        $theme = $request->validate(['ui_theme' => ['required', Rule::in(['default', 'naruto'])]])['ui_theme'];
        $user->update($data);
        $this->saveUiTheme($user, $theme);
        $user->roles()->sync([$request->role_id]);

        $this->auditController->audit($request,
            'user.updated',
            'Pengguna dashboard diperbarui.',
            $user
        );

        return back()->with(
            'success',
            'Pengguna dashboard berhasil diperbarui.'
        );
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_if(
            $user->is(Auth::user()),
            422,
            'Akun yang sedang digunakan tidak dapat dihapus.'
        );

        $user->delete();

        $this->auditController->audit(request(),
            'user.deleted',
            'Pengguna dashboard dihapus.',
            $user
        );

        return back()->with(
            'success',
            'Pengguna dashboard berhasil dihapus.'
        );
    }

    private function saveUiTheme(User $user, string $theme): void
    {
        $preference = DB::table('user_dashboard_preferences')->where('user_id', $user->id)->first();
        $settings = json_decode($preference->settings ?? '{}', true) ?: [];
        $settings['ui_theme'] = $theme;
        DB::table('user_dashboard_preferences')->updateOrInsert(
            ['user_id' => $user->id],
            ['settings' => json_encode($settings), 'updated_at' => now(), 'created_at' => $preference?->created_at ?? now()]
        );
    }
}
