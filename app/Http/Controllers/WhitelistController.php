<?php

namespace App\Http\Controllers;

use App\Models\WhitelistEntry;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WhitelistController extends Controller
{
    protected AuditController $auditController;

    public function __construct(AuditController $auditController)
    {
        $this->auditController = $auditController;
    }

    /**
     * INDEX
     */
    public function index(): View
    {
        return view('dashboard.management.telegram.whitelist', [
            'entries' => WhitelistEntry::with('user.roles')->latest()->paginate(15),
            'users' => User::with('roles')->orderBy('name')->get(['id', 'name', 'email']),
            'canManage' => request()->user()->hasPermission('telegram.whitelist.manage'),
        ]);
    }

    /**
     * STORE
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'chat_id' => [
                'required',
                'string',
                'regex:/^[1-9][0-9]*$/',
                'max:64',
                'unique:whitelist_entries,chat_id',
            ],
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ], [
            'chat_id.regex' => 'ID User Telegram harus berupa angka positif; ID grup tidak dapat digunakan.',
        ]);

        $data['name'] = User::findOrFail($data['user_id'])->name;
        $entry = WhitelistEntry::create($data);

        $this->auditController->audit(
            $request,
            'whitelist.created',
            'Whitelist Telegram '.$entry->chat_id.' ditambahkan.',
            $entry
        );

        return back()->with(
            'success',
            'Whitelist Telegram berhasil ditambahkan.'
        );
    }

    /**
     * UPDATE
     */
    public function update(
        Request $request,
        WhitelistEntry $entry
    ): RedirectResponse {
        $data = $request->validate([
            'chat_id' => [
                'required',
                'string',
                'regex:/^[1-9][0-9]*$/',
                'max:64',
                'unique:whitelist_entries,chat_id,'.$entry->id,
            ],
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ], [
            'chat_id.regex' => 'ID User Telegram harus berupa angka positif; ID grup tidak dapat digunakan.',
        ]);

        $data['name'] = User::findOrFail($data['user_id'])->name;
        $entry->update($data);

        $this->auditController->audit(
            $request,
            'whitelist.updated',
            'Whitelist Telegram '.$entry->chat_id.' diperbarui.',
            $entry
        );

        return back()->with(
            'success',
            'Whitelist Telegram berhasil diperbarui.'
        );
    }

    /**
     * DESTROY
     */
    public function destroy(
        Request $request,
        WhitelistEntry $entry
    ): RedirectResponse {


        $entry->delete();

        $this->auditController->audit(
            $request,
            'whitelist.deleted',
            'Whitelist Telegram '.$entry->chat_id.' dihapus.',
            $entry
        );

        return back()->with(
            'success',
            'Whitelist Telegram berhasil dihapus.'
        );
    }
}
