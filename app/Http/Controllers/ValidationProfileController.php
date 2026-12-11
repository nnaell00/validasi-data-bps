<?php

namespace App\Http\Controllers;

use App\Models\ValidationProfile;
use App\Models\ValidationRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ValidationProfileController extends Controller
{
    /**
     * Menampilkan daftar profil validasi data.
     */
    public function index(): View
    {
        $profiles = ValidationProfile::withCount('rules')
            ->with('creator')
            ->latest()
            ->paginate(10);

        return view('profiles.index', compact('profiles'));
    }

    /**
     * Menampilkan rincian profil validasi beserta aturan-aturan tiap kolom.
     */
    public function show(ValidationProfile $profile): View
    {
        $profile->load(['rules', 'creator'])->loadCount('activeRules');

        return view('profiles.show', compact('profile'));
    }

    /**
     * Mengubah status aktif / non-aktif profil validasi.
     */
    public function toggleStatus(ValidationProfile $profile): RedirectResponse
    {
        $profile->update([
            'is_active' => ! $profile->is_active,
        ]);

        $statusText = $profile->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Profil {$profile->name} berhasil {$statusText}.");
    }

    /**
     * Mengubah status aktif / non-aktif satu aturan validasi tertentu.
     */
    public function toggleRuleStatus(ValidationProfile $profile, ValidationRule $rule): RedirectResponse
    {
        if ($rule->validation_profile_id !== $profile->id) {
            abort(404);
        }

        if (! $rule->is_active && $profile->slug === 'petugas-olah-vpkrt') {
            $parameters = $rule->parameters ?? [];
            $missingConfiguration = match ($rule->validation_type) {
                'in_list' => empty($parameters['options']),
                'regex' => empty($parameters['pattern']),
                'age_matches_date' => empty($parameters['reference_date']),
                'wilayah_match' => empty($parameters['mapping']),
                default => false,
            };

            if ($rule->needs_confirmation || $missingConfiguration) {
                return back()->with(
                    'error',
                    $missingConfiguration
                        ? "Lengkapi parameter aturan '{$rule->rule_name}' sebelum mengaktifkannya."
                        : "Konfirmasi BPS untuk aturan '{$rule->rule_name}' belum ditandai selesai.",
                );
            }
        }

        $rule->update([
            'is_active' => ! $rule->is_active,
        ]);

        $statusText = $rule->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Aturan untuk kolom '{$rule->column_name}' berhasil {$statusText}.");
    }

    /**
     * Menampilkan form edit aturan validasi.
     */
    public function editRule(ValidationProfile $profile, ValidationRule $rule): View
    {
        if ($rule->validation_profile_id !== $profile->id) {
            abort(404);
        }

        return view('profiles.edit-rule', compact('profile', 'rule'));
    }

    /**
     * Update rule metadata and the parameters used by its validation type.
     */
    public function updateRule(Request $request, ValidationProfile $profile, ValidationRule $rule): RedirectResponse
    {
        if ($rule->validation_profile_id !== $profile->id) {
            abort(404);
        }

        $validated = $request->validate([
            'rule_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'error_message' => ['required', 'string', 'max:255'],
            'is_required' => ['sometimes', 'boolean'],
            'needs_confirmation' => ['sometimes', 'boolean'],
            'confirmation_note' => ['nullable', 'string', 'max:500'],
            'pattern' => ['nullable', 'string', 'max:255'],
            'options' => ['nullable', 'string', 'max:5000'],
            'formats' => ['nullable', 'string', 'max:500'],
            'min' => ['nullable', 'integer'],
            'max' => ['nullable', 'integer'],
            'min_length' => ['nullable', 'integer', 'min:0'],
            'not_numeric_only' => ['sometimes', 'boolean'],
            'reference_date' => ['nullable', 'date_format:Y-m-d'],
            'paired_columns' => ['nullable', 'array', 'size:2'],
            'paired_columns.*' => ['required', 'string', 'max:100'],
            'wilayah_mapping' => ['nullable', 'json', 'max:20000'],
            'suggestion' => ['nullable', 'string', 'max:500'],
        ], [
            'error_message.required' => 'Pesan kesalahan anomali wajib diisi.',
        ]);

        if ($request->filled('pattern')) {
            try {
                $isValidPattern = @preg_match($request->string('pattern')->toString(), '') !== false;
            } catch (\ValueError) {
                $isValidPattern = false;
            }

            if (! $isValidPattern) {
                return back()->withErrors([
                    'pattern' => 'Pola regex tidak valid.',
                ])->withInput();
            }
        }

        $params = $rule->parameters ?? [];
        if (in_array($rule->validation_type, ['regex', 'phone'], true) && array_key_exists('pattern', $validated)) {
            $params['pattern'] = $validated['pattern'] ?? '';
        }
        if ($rule->validation_type === 'in_list' && array_key_exists('options', $validated)) {
            $params['options'] = array_values(array_unique(array_filter(
                array_map('trim', preg_split('/\R/u', $validated['options'] ?? '') ?: []),
                static fn (string $option): bool => $option !== '',
            )));
        }
        if ($rule->validation_type === 'date_format' && array_key_exists('formats', $validated)) {
            $formats = array_values(array_filter(
                array_map('trim', preg_split('/[\r\n|]+/u', $validated['formats'] ?? '') ?: []),
                static fn (string $format): bool => $format !== '',
            ));
            $params['format'] = implode('|', $formats);
        }
        if (in_array($rule->validation_type, ['numeric', 'integer', 'text', 'none'], true)) {
            $limits = in_array($rule->validation_type, ['numeric', 'integer'], true)
                ? ['min', 'max']
                : ['min_length'];

            foreach ($limits as $limit) {
                if (array_key_exists($limit, $validated)) {
                    if ($validated[$limit] === null) {
                        unset($params[$limit]);
                    } else {
                        $params[$limit] = $validated[$limit];
                    }
                }
            }
            if ($rule->validation_type === 'text') {
                $params['not_numeric_only'] = $request->boolean('not_numeric_only');
            }
        }
        if ($rule->validation_type === 'age_matches_date' && array_key_exists('reference_date', $validated)) {
            $params['reference_date'] = $validated['reference_date'] ?? '';
        }
        if ($rule->validation_type === 'paired_required' && array_key_exists('paired_columns', $validated)) {
            $params['columns'] = array_values($validated['paired_columns']);
        }
        if ($rule->validation_type === 'wilayah_match' && array_key_exists('wilayah_mapping', $validated)) {
            $mapping = json_decode($validated['wilayah_mapping'] ?? '[]', true);
            if (! is_array($mapping) || array_filter($mapping, static fn (mixed $district): bool => ! is_string($district)) !== []) {
                return back()->withErrors([
                    'wilayah_mapping' => 'Referensi wilayah harus berupa objek JSON berisi nama desa dan kecamatan.',
                ])->withInput();
            }
            $params['mapping'] = $mapping;
        }
        if (array_key_exists('suggestion', $validated)) {
            $params['suggestion'] = $validated['suggestion'] ?? '';
        }

        $rule->update([
            'rule_name' => $validated['rule_name'] ?? $rule->rule_name ?? $rule->column_name,
            'description' => $validated['description'] ?? null,
            'error_message' => $validated['error_message'],
            'is_required' => $profile->slug === 'data-kepegawaian' && $rule->column_name === 'No. WA'
                ? true
                : $request->boolean('is_required'),
            'needs_confirmation' => $request->boolean('needs_confirmation'),
            'confirmation_note' => $validated['confirmation_note'] ?? null,
            'parameters' => $params,
        ]);

        return redirect()->route('profiles.show', $profile)
            ->with('success', "Aturan validasi untuk kolom '{$rule->column_name}' berhasil diperbarui.");
    }
}
