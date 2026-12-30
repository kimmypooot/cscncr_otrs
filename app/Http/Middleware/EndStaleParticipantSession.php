<?php

namespace App\Http\Middleware;

use App\Models\ParticipantProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Logs a participant out everywhere else once their password changes, as authenticateSessions() does for staff. */
class EndStaleParticipantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $email = $session->get('participant_email');

        if ($email !== null && $session->get('participant_key', '') !== ParticipantProfile::sessionKey($email)) {
            $session->forget(['participant_email', 'participant_key', 'participant_reset', 'participant_google']);
        }

        return $next($request);
    }
}
