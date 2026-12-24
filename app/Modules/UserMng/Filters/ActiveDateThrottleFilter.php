<?php

declare(strict_types=1);

namespace Modules\UserMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * ActiveDateThrottleFilter
 *
 * Replaces Shield's per-request `users.last_active` UPDATE (`Auth::$recordActiveDate = false`)
 * with a throttled after-filter that writes `last_active` at most once every 5 minutes (300s)
 * for both authenticated web sessions and stateless Bearer PAT (`/api/v1/*`) requests without
 * starting PHP sessions on cookie-less guests (`[KI-21]`).
 */
final class ActiveDateThrottleFilter implements FilterInterface
{
    /**
     * Minimum interval in seconds between consecutive `shield_users.last_active` updates.
     *
     * @var int
     */
    public const THROTTLE_SECONDS = 300;

    /**
     * Session key storing the Unix timestamp of the last recorded web active-date write.
     *
     * @var string
     */
    public const SESSION_STAMP_KEY = '_ci4_last_active_ts';

    /**
     * Pre-controller hook (no-op).
     *
     * @param RequestInterface  $request   Incoming HTTP request
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return null
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    /**
     * Updates `shield_users.last_active` at most once per `THROTTLE_SECONDS` for active web
     * session actors and in-memory authenticated Bearer PAT actors.
     *
     * @param RequestInterface  $request   Incoming HTTP request
     * @param ResponseInterface $response  Outgoing HTTP response
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return null
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $isSelfTest = is_cli() && ($arguments[0] ?? '') === 'selftest_active_date';
        if ((is_cli() && ! $isSelfTest) || ! ($request instanceof IncomingRequest) || ! function_exists('auth')) {
            return null;
        }

        $now = time();

        // 1. Authenticated web session (never starts a session if inactive)
        if ($isSelfTest || session_status() === PHP_SESSION_ACTIVE) {
            try {
                $sessionField = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                $session      = session();
                if ($session->has($sessionField)) {
                    $lastTs = (int) ($session->get(self::SESSION_STAMP_KEY) ?? 0);
                    if (($now - $lastTs) >= self::THROTTLE_SECONDS) {
                        $sessionAuth = auth('session')->getAuthenticator();
                        if ($sessionAuth->loggedIn()) {
                            $sessionAuth->recordActiveDate();
                            $session->set(self::SESSION_STAMP_KEY, $now);
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 2. Stateless Bearer PAT actor (reads only already-hydrated in-memory authenticator state)
        try {
            $tokenAuth = auth('tokens')->getAuthenticator();
            $tokenUser = $tokenAuth->getUser();
            if ($tokenUser !== null) {
                $lastActive = $tokenUser->last_active;
                if (! ($lastActive instanceof Time) || ($now - $lastActive->getTimestamp()) >= self::THROTTLE_SECONDS) {
                    $tokenAuth->recordActiveDate();
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }
}
