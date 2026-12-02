<?php

namespace App\Identity;

use Boma\Laravel\Identity\Contracts\ChecksIdentitySession;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * Enkätens egen spärr för pågående sessioner: en avstängd lärare (is_banned)
 * loggas ut vid nästa anrop, även ett konto utan boma.nu-koppling. Anropas av
 * paketets mellanlager boma.identity-session, som också loggar ut en spärrad,
 * återkallad eller raderad identitet.
 */
class EnkatSessionCheck implements ChecksIdentitySession
{
    public function allows(Request $request, Authenticatable $user): bool
    {
        return ! $user->is_banned;
    }
}
