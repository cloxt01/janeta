<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Models\Odp;
use App\Services\Network\KmzImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class OdpController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'max:20'],
            'kind' => ['nullable', 'in:odp,dp,tube'],
            'status' => ['nullable', 'in:named,unnamed'],
        ]);

        $query = Odp::query();

        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($query) use ($term) {
                $query->where('name', 'like', $term)
                    ->orWhere('cluster', 'like', $term)
                    ->orWhere('rk', 'like', $term)
                    ->orWhere('out_port', 'like', $term)
                    ->orWhere('folder_path', 'like', $term);
            });
        }

        if (! empty($filters['branch'])) {
            $query->where('branch', $filters['branch']);
        }

        if (! empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }

        if (($filters['status'] ?? null) === 'named') {
            $query->where('is_named', true);
        } elseif (($filters['status'] ?? null) === 'unnamed') {
            $query->where('is_named', false);
        }

        $total = (clone $query)->count();
        $named = (clone $query)->where('is_named', true)->count();
        $odps = $query->orderBy('branch')
            ->orderBy('cluster')
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('dashboard.network.odps', [
            'odps' => $odps,
            'mapPoints' => $odps->getCollection()->map(fn (Odp $odp) => [
                'name' => $odp->name,
                'kind' => $odp->kind,
                'branch' => $odp->branch,
                'cluster' => $odp->cluster,
                'rk' => $odp->rk,
                'splitter' => $odp->splitter,
                'latitude' => $odp->latitude,
                'longitude' => $odp->longitude,
            ])->values(),
            'branches' => Odp::query()->whereNotNull('branch')->distinct()->orderBy('branch')->pluck('branch'),
            'filters' => $filters,
            'summary' => [
                'total' => $total,
                'named' => $named,
                'unnamed' => $total - $named,
            ],
        ]);
    }

    public function import(Request $request, KmzImporter $importer): RedirectResponse
    {
        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'max:65536',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value instanceof UploadedFile
                        && ! in_array(strtolower($value->getClientOriginalExtension()), ['kmz', 'kml'], true)) {
                        $fail('File harus berformat .kmz atau .kml.');
                    }
                },
            ],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $extension = strtolower($file->getClientOriginalExtension());
        $directory = storage_path('app/private/kmz-import');
        File::ensureDirectoryExists($directory);

        $filename = Str::uuid().'.'.$extension;
        $path = $directory.DIRECTORY_SEPARATOR.$filename;

        try {
            $file->move($directory, $filename);
            $count = DB::transaction(fn () => $importer->import($path));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        } finally {
            if (is_file($path) && ! unlink($path)) {
                throw new RuntimeException('File sementara KMZ/KML tidak berhasil dihapus.');
            }
        }

        return redirect()->route('network.odps.index')
            ->with('success', "Impor selesai: {$count} titik ODP diproses.");
    }
}
