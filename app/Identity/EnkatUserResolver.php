<?php

namespace App\Identity;

use App\Models\User;
use Boma\Laravel\Identity\Contracts\ResolvesIdentityUser;
use Boma\Laravel\Identity\IdentityClaims;
use Boma\Laravel\Identity\IdentityState;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lärarinloggning via boma.nu-kontot. Paketet har redan kontrollerat state,
 * PKCE, nonce, signatur och verifierad e-post, och nekat en spärrad identitet.
 *
 * Konton kopplas via det permanenta OIDC-subject (users.auth_subject); konton
 * från Basen-tiden (basen_subject) länkas en gång via verifierad e-post. En
 * avstängd lärare (is_banned) släpps inte in, och dess profil ändras inte.
 */
class EnkatUserResolver implements ResolvesIdentityUser
{
    public function resolve(Request $request, IdentityClaims $claims, ?Authenticatable $existing): Authenticatable|Response
    {
        if ($claims->email === null || ! $claims->emailVerified) {
            throw new RuntimeException('Kontot saknar en verifierad e-postadress.');
        }

        $email = Str::lower(trim($claims->email));
        $name = trim((string) ($claims->name ?? 'Teacher'));

        $user = $existing instanceof User ? $existing : null;
        $linkBySubject = false;

        if ($user === null) {
            // Engångsfallback via verifierad e-post för konton från Basen-tiden.
            $user = User::query()
                ->whereNull('auth_subject')
                ->whereRaw('lower(email) = ?', [$email])
                ->first();
            $linkBySubject = $user !== null;
        }

        if ($user === null) {
            return User::create([
                'auth_subject' => $claims->subject,
                'name' => $name,
                'email' => $email,
                'password' => Str::random(32),
                'email_verified_at' => now(),
            ]);
        }

        if ($user->is_banned) {
            return redirect()->route('home')->withErrors([
                'banned' => 'Ditt konto har avstängts.'.($user->ban_reason ? ' Anledning: '.$user->ban_reason : ''),
            ]);
        }

        // Paketet nekar en spärrad identitet igen efter resolvern; profilen ändras inte.
        if (IdentityState::isBlocked($user)) {
            return $user;
        }

        if (! $linkBySubject) {
            $emailOwner = User::query()
                ->whereRaw('lower(email) = ?', [$email])
                ->whereKeyNot($user->getKey())
                ->exists();
            if ($emailOwner) {
                throw new RuntimeException('E-postadressen används redan av ett annat konto.');
            }
        }

        $user->update([
            ...($linkBySubject ? ['auth_subject' => $claims->subject] : []),
            'name' => $name ?: $user->name,
            'email' => $email,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ]);

        return $user;
    }
}
