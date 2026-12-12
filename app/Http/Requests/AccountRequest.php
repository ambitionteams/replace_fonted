<?php

namespace App\Http\Requests;

/**
 * Client profile + billing address. The login email is not here on purpose: only staff change a client's email
 * (admin.clients.email, owner rule 2026-12-12), so a stolen session cannot take over the account.
 */
class AccountRequest extends BillingDetailsRequest {}
