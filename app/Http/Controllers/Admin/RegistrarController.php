<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Registrar;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Registrar accounts. Secret fields are write-only (encrypted JSON); a blank secret on save keeps the stored one. */
class RegistrarController extends Controller
{
    public function index(): View
    {
        $existing = Registrar::withCount('domains')->get()->keyBy('module');
        $registrars = collect(Registrar::modules())->map(fn ($info, $module) => $existing[$module] ?? new Registrar([
            'module' => $module, 'name' => $info['label'], 'sandbox' => true, 'is_active' => false,
        ]));

        return view('admin.registrars', ['registrars' => $registrars]);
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

        $registrar = Registrar::firstOrNew(['module' => $module], ['name' => Registrar::modules()[$module]['label']]);
        $credentials = $registrar->credentials ?? [];
        foreach ($fields as $key => [$label, $secret]) {
            $value = trim((string) ($data['credentials'][$key] ?? ''));
            if ($value !== '' || ! $secret) {
                $credentials[$key] = $value; // secrets: blank keeps the stored value
            }
        }

        DB::transaction(function () use ($registrar, $credentials, $request, $data) {
            if ($request->boolean('is_default')) {
                Registrar::where('module', '!=', $registrar->module)->update(['is_default' => false]);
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
        $registrar = Registrar::where('module', $module)->firstOrFail();
        if ($registrar->isManual()) {
            return redirect()->to(route('admin.registrars').'#reg-'.$module)->with('error', $registrar->label().' has no API: there is no connection to test.');
        }
        $result = $ops->driver($registrar)->testConnection();
        Audit::log('registrar.tested', $registrar, ['ok' => $result['ok']]);

        return redirect()->to(route('admin.registrars').'#reg-'.$module)->with($result['ok'] ? 'status' : 'error', $registrar->label().': '.$result['message']);
    }
}
