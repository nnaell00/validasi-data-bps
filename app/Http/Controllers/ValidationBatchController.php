<?php

namespace App\Http\Controllers;

use App\Models\BatchRow;
use App\Models\ValidationBatch;
use App\Models\ValidationProfile;
use App\Services\DummyDataGenerator;
use App\Services\ExcelDataParser;
use App\Services\ProfileColumnMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ValidationBatchController extends Controller
{
    /**
     * Menampilkan riwayat unggahan berkas validasi.
     */
    public function index(): View
    {
        $user = Auth::user();

        $batches = ValidationBatch::with(['profile', 'user'])
            ->when(! $user->isAdmin(), function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->latest()
            ->paginate(10);

        return view('batches.index', compact('batches'));
    }

    /**
     * Menampilkan form unggah file Excel data.
     */
    public function create(): View
    {
        $profiles = ValidationProfile::query()
            ->where('is_active', true)
            ->with('rules')
            ->withCount('activeRules')
            ->get();
        $profileStructures = $profiles->mapWithKeys(function (ValidationProfile $profile): array {
            $structure = $profile->slug === 'data-kepegawaian'
                ? 'No., Nama, NIP, Stat.Jabatan, Pangkat, Gol.Akhir, TMT Gol., Pendidikan (SK), Tgl.Lulus (SK), Jenis Kelamin, Tgl.Lahir, NIK, [3 Kolom Sumber Cadangan], MK, Pengingat SKS, Pengingat Pensiun, Pengingat KGB, No. WA.'
                : $profile->rules
                    ->whereBetween('column_index', [0, 14])
                    ->sortBy('column_index')
                    ->pluck('column_name')
                    ->implode(', ');

            return [$profile->id => $structure];
        });

        return view('batches.create', compact('profiles', 'profileStructures'));
    }

    /**
     * Memproses file Excel yang diunggah dan menyimpannya ke database.
     */
    public function store(
        Request $request,
        ExcelDataParser $parser,
        ProfileColumnMapper $columnMapper,
    ): RedirectResponse {
        $request->validate([
            'validation_profile_id' => ['required', 'exists:validation_profiles,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'], // Maksimal 10MB
        ], [
            'validation_profile_id.required' => 'Profil validasi data wajib dipilih.',
            'file.required' => 'File Excel wajib dipilih.',
            'file.mimes' => 'Format berkas harus berekstensi .xlsx atau .xls.',
            'file.max' => 'Ukuran file tidak boleh melebihi 10 MB.',
        ]);

        $uploadedFile = $request->file('file');
        $fileName = $uploadedFile->getClientOriginalName();
        $storedPath = $uploadedFile->store('excel_uploads', 'local');

        $profile = ValidationProfile::findOrFail($request->integer('validation_profile_id'));
        $fullPath = Storage::disk('local')->path($storedPath);
        $parsed = $parser->parse($fullPath, $profile->slug);

        if ($parsed['header_row_index'] === null) {
            Storage::disk('local')->delete($storedPath);

            return back()->withErrors([
                'file' => $profile->slug === 'petugas-olah-vpkrt'
                    ? 'Baris header Petugas Olah VPKRT tidak ditemukan. Pastikan file berisi struktur 15 kolom profil VPKRT.'
                    : 'Baris header Data Kepegawaian tidak ditemukan. Pastikan terdapat kolom seperti Nama/NIP dan setidaknya satu kolom profil yang dikenali.',
            ]);
        }

        if ($profile->slug === 'petugas-olah-vpkrt') {
            $headerIssues = $columnMapper->headerIssues($profile->slug, $parsed['headers']);
            if (array_filter($headerIssues) !== []) {
                Storage::disk('local')->delete($storedPath);
                $messages = [];

                if ($headerIssues['missing'] !== []) {
                    $messages[] = 'kolom wajib tidak ditemukan: '.implode(', ', $headerIssues['missing']);
                }
                if ($headerIssues['unknown'] !== []) {
                    $messages[] = 'header tidak dikenali: '.implode(', ', $headerIssues['unknown']);
                }
                if ($headerIssues['duplicates'] !== []) {
                    $messages[] = 'header duplikat: '.implode(', ', $headerIssues['duplicates']);
                }
                if ($headerIssues['misplaced'] !== []) {
                    $messages[] = 'kolom tidak sesuai urutan: '.implode(', ', array_unique($headerIssues['misplaced']));
                }

                return back()->withErrors([
                    'file' => 'Struktur header Petugas Olah VPKRT tidak sesuai ('.implode('; ', $messages).').',
                ]);
            }
        }

        $mapping = $columnMapper->resolve($profile->slug, $parsed['headers']);
        if ($mapping['ambiguous'] !== []) {
            Storage::disk('local')->delete($storedPath);
            $ambiguousNames = implode(', ', array_keys($mapping['ambiguous']));

            return back()->withErrors([
                'file' => "Beberapa header memetakan ke field yang sama ({$ambiguousNames}). Hapus atau ubah salah satu kolom agar sumber data tidak dipilih secara ambigu.",
            ]);
        }

        if (empty($parsed['rows'])) {
            Storage::disk('local')->delete($storedPath);

            return back()->with('error', 'File Excel kosong atau tidak memiliki baris data.');
        }

        $batch = ValidationBatch::create([
            'user_id' => Auth::id(),
            'validation_profile_id' => $profile->id,
            'file_name' => $fileName,
            'file_path' => $storedPath,
            'total_rows' => count($parsed['rows']),
            'status' => 'uploaded',
            'headers' => $parsed['headers'],
            'summary' => [
                'total_rows' => count($parsed['rows']),
                'valid_rows' => 0,
                'anomalous_rows' => 0,
                'total_anomalies' => 0,
                'total_corrected' => 0,
            ],
        ]);

        // Simpan baris data mentah ke tabel batch_rows (Data sumber aman dan terjaga)
        foreach ($parsed['rows'] as $index => $rowData) {
            BatchRow::create([
                'validation_batch_id' => $batch->id,
                'row_index' => $index,
                'row_number' => $index + 1,
                'original_data' => $rowData,
                'current_data' => $rowData,
                'has_anomalies' => false,
                'is_corrected' => false,
            ]);
        }

        return redirect()->route('batches.preview', $batch)
            ->with('success', "File '{$fileName}' berhasil diunggah ({$batch->total_rows} baris data ditemukan). Silakan periksa pratinjau data mentah di bawah.");
    }

    /**
     * Menampilkan pratinjau data mentah Excel sebelum divalidasi.
     */
    public function preview(ValidationBatch $batch): View
    {
        Gate::authorize('view', $batch);

        $batch->load(['profile', 'user']);
        $rows = $batch->rows()->paginate(15);

        return view('batches.preview', compact('batch', 'rows'));
    }

    /**
     * Mengunduh file template Excel sintetis (dummy) untuk demonstrasi & pengujian TA.
     */
    public function downloadDummy(Request $request, DummyDataGenerator $generator): BinaryFileResponse
    {
        $profileSlug = $request->query('profile', 'data-kepegawaian');
        if (! in_array($profileSlug, ['data-kepegawaian', 'petugas-olah-vpkrt'], true)) {
            abort(404);
        }

        $isVpkrt = $profileSlug === 'petugas-olah-vpkrt';
        $dataset = $request->query('dataset', 'normal');
        if (
            ($isVpkrt && ! in_array($dataset, ['normal', 'anomaly'], true))
            || (! $isVpkrt && $dataset !== 'normal')
        ) {
            abort(404);
        }

        $filePath = match (true) {
            ! $isVpkrt => $generator->generate(),
            $dataset === 'anomaly' => $generator->generateVpkrtAnomalyCases(),
            default => $generator->generateVpkrt(),
        };
        $downloadName = match (true) {
            ! $isVpkrt => 'data_kepegawaian_dummy_bps_purwakarta.xlsx',
            $dataset === 'anomaly' => 'petugas_olah_vpkrt_uji_anomali.xlsx',
            default => 'petugas_olah_vpkrt_dummy.xlsx',
        };

        return response()->download(
            $filePath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
