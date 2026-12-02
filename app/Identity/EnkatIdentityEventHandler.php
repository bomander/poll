<?php

namespace App\Identity;

use App\Models\PollSession;
use Boma\Laravel\Identity\IdentityState;
use Boma\Laravel\IdentityEvents\IdentityEvent;
use Boma\Laravel\IdentityEvents\IdentityEventHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Enkätens följd av identitetshändelser: lärarens aktiva omgångar stängs och
 * låses, så att en spärrad eller raderad lärare inte har öppna omröstningar
 * kvar. Det gäller deleted, och disabled och application_revoked när
 * händelsen faktiskt har ändrat statusen; en äldre händelse som paketet bara
 * återkallar sessionerna för stänger ingenting. sessions_revoked stänger inte.
 */
class EnkatIdentityEventHandler extends IdentityEventHandler
{
    public function revoked(Model $user, IdentityEvent $event): void
    {
        if (! $this->closesPollSessions($user, $event)) {
            return;
        }

        PollSession::query()
            ->whereHas('poll', fn ($query) => $query->where('user_id', $user->getKey()))
            ->where('status', 'active')
            ->update([
                'status' => 'closed',
                'locked' => true,
                'ended_at' => $event->occurredAt,
            ]);
    }

    private function closesPollSessions(Model $user, IdentityEvent $event): bool
    {
        $applied = fn (string $column): bool => IdentityState::date($user, $column)?->getTimestamp() === $event->occurredAt->getTimestamp();

        return match ($event->type) {
            IdentityEvent::DELETED => true,
            IdentityEvent::DISABLED => $applied('disabled_at'),
            IdentityEvent::APPLICATION_REVOKED => $applied('application_revoked_at'),
            default => false,
        };
    }
}
