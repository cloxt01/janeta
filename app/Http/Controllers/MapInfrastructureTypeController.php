<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MapInfrastructureTypeController extends Controller
{
    public const TYPES = ['odp', 'closure', 'handhole', 'hh_rencana', 'rk', 'tiang', 'titik'];

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['kind' => ['required', Rule::in(self::TYPES)]]);
        $table = DB::connection('mysql')->table('odps');
        abort_unless((clone $table)->where('id', $id)->exists(), 404);
        $table->where('id', $id)->update(['kind' => $data['kind']]);

        return response()->json(['id' => $id, 'kind' => $data['kind']]);
    }
}
