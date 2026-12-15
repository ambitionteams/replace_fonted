<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DomainTld;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Registrar accounts. Secret fields are write-only (encrypted JSON); a blank secret on save keeps the stored one.
 * "How each extension is bought" (owner 2026-12-14): per TLD, Manual (staff buy it and press Mark active) or Automatic
 * (a paid registration / renewal goes straight to the picked registrar's API), plus the registrar its orders go to.
 */
class RegistrarController extends Controller
{
    public function index(): View
    {
        $existing = Registrar::withCount('domains')->orderByDesc('id')->get()->keyBy('module'); // first account of each module
        $registrars = collect(Registrar::modules())->map(fn ($info, $module) => $existing[$module] ?? new Registrar([
            'module' => $module, 'name' => $info['label'], 'sandbox' => true, 'is_active' => false,
        ]));

        return view('admin.registrars', [
            'registrars' => $registrars,
            'tlds' => DomainTld::orderByDesc('is_active')->orderBy('sort_order')->orderBy('tld')->get(),
            'active' => Registrar::where('is_active', true)->orderBy('name')->get(),
            // More accounts of a registrar, added from Domain mapping.
            'extraAccounts' => Registrar::withCount('domains')->whereNotIn('id', $existing->pluck('id')->filter())->orderBy('module')->orderBy('name')->get(),
            'default' => Registrar::where('is_active', true)->where('is_default', true)->first(),
        ]);
    }

    /** Saves the buying mode (manual / automatic) and the registrar of every extension. */
    public function buying(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tlds' => ['required', 'array'],
            'tlds.*.mode' => ['required', Rule::in(['manual', 'auto'])],
            'tlds.*.registrar_id' => ['nullable', 'integer', Rule::exists('registrars', 'id')],
        ]);
        $changed = [];
        foreach (DomainTld::whereIn('id', array_keys($data['tlds']))->get() as $tld) {
            $input = $data['tlds'][$tld->id];
            $values = ['auto_purchase' => $input['mode'] === 'auto', 'registrar_id' => ($input['registrar_id'] ?? null) ?: null];
            if ($values['auto_purchase'] !== (bool) $tld->auto_purchase || $values['registrar_id'] !== $tld->registrar_id) {
                $tld->update($values);
                $changed[$tld->tld] = $input['mode'].($values['registrar_id'] ? ' #'.$values['registrar_id'] : '');
            }
        }
        $changed && Audit::log('registrar.tld_buying', null, $changed);

        return redirect()->to(route('admin.registrars').'#buying')->with('status', $changed
            ? count($changed).' '.str('extension')->plural(count($changed)).' updated.'
            : 'Nothing changed.');
    }

    public function update(Request $request, string $module): RedirectResponse
    {
        abort_unless(isset(Registrar::modules()[$module]), 404);
        $fields = Registrar::modules()[$module]['fields'];

        $rules = ['tlds' => ['nullable', 'string', 'max:1000']];
        foreach ($fields as $key => [$label]) {
            $rules["credentials.{$key}"] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules);

        $registrar = Registrar::primaryFor($module) ?? new Registrar(['module' => $module, 'name' => Registrar::modules()[$module]['label']]);
        $credentials = $registrar->credentials ?? [];
        foreach ($fields as $key => [$label, $secret]) {
            $value = trim((string) ($data['credentials'][$key] ?? ''));
            if ($value !== '' || ! $secret) {
                $credentials[$key] = $value; // secrets: blank keeps the stored value
            }
        }

        DB::transaction(function () use ($registrar, $credentials, $request, $data) {
            if ($request->boolean('is_default')) {
                Registrar::when($registrar->exists, fn ($q) => $q->whereKeyNot($registrar->id))->update(['is_default' => false]);
            }
            $registrar->fill([
                'credentials' => $credentials,
                'sandbox' => $request->boolean('sandbox'),
                'is_active' => $request->boolean('is_active'),
                'is_default' => $request->boolean('is_default'),
                'tlds' => array_values(array_filter(array_map(fn ($t) => strtolower(ltrim(trim($t), '.')), preg_split('/[\s,]+/', (string) ($data['tlds'] ?? ''))))) ?: null,
            ])->save();
        });
        Audit::log('registrar.updated', $registrar, ['module' => $module, 'active' => $registrar->is_active]);

        return redirect()->to(route('admin.registrars').'#reg-'.$module)->with('status', $registrar->label().' saved.');
    }

    public function test(string $module, DomainOperations $ops): RedirectResponse
    {
        $registrar = Registrar::primaryFor($module) ?? abort(404);
        if ($registrar->isManual()) {
            return redirect()->to(route('admin.registrars').'#reg-'.$module)->with('error', $registrar->label().' has no API: there is no connection to test.');
        }
        $result = $ops->driver($registrar)->testConnection();
        Audit::log('registrar.tested', $registrar, ['ok' => $result['ok']]);

        return redirect()->to(route('admin.registrars').'#reg-'.$module)->with($result['ok'] ? 'status' : 'error', $registrar->label().': '.$result['message']);
    }
}
