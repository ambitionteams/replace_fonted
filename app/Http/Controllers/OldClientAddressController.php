<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Bookmarks and links in old WHMCS mails (/user/...): the matching page here (config ambition.old_client_pages) with a
 * 301, anything unknown to the client login (a signed-in client goes on to the dashboard from there).
 */
class OldClientAddressController extends Controller
{
    public function page(Request $request, string $page = ''): RedirectResponse
    {
        // WHMCS also wrote its addresses as index.php?rp=/login and index.php/login.
        $rp = $request->query('rp');
        $page = trim(preg_replace('~^index\.php(/|$)~', '', is_string($rp) ? ltrim($rp, '/') : $page), '/');
        $action = $request->query('action');
        $pages = config('ambition.old_client_pages');

        if (is_string($action) && isset($pages[$page.'?action='.$action])) {
            return redirect()->route($pages[$page.'?action='.$action], [], 301);
        }
        // knowledgebase/12/some-article.html -> knowledgebase
        for ($path = $page; $path !== ''; $path = str_contains($path, '/') ? substr($path, 0, strrpos($path, '/')) : '') {
            if (isset($pages[$path])) {
                return redirect()->route($pages[$path], [], 301);
            }
        }

        return redirect()->route('login'); // not permanent: a browser must not remember it
    }

    /** viewinvoice.php?id=N: the client's own invoice with that WHMCS number, else the invoice list (the same answer for a number of somebody else). */
    public function invoice(Request $request): RedirectResponse
    {
        $id = $request->query('id');
        $invoice = is_string($id) && preg_match('/^\d{1,12}$/', $id)
            ? $request->user()->invoices()->where('legacy_whmcs_invoice_id', (int) $id)->value('id') : null;

        return $invoice ? redirect()->route('dashboard.invoices.show', $invoice) : redirect()->route('dashboard.invoices');
    }
}
