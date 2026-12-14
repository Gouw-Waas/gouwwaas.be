<?php

namespace App\Auth;

use Illuminate\Contracts\Session\Session;

/**
 * What we remember about a scouts member who logged in through Keycloak. Lives in the
 * session only: the person is never stored in the database.
 */
class MemberSession
{
    private const KEY = 'member';

    // Its own key, so start() can never erase it.
    private const PREFERRED_KEY = 'member_preferred_account';

    /**
     * @param  list<int>  $accountIds
     */
    public static function start(Session $session, string $name, array $accountIds, ?string $email = null): void
    {
        $session->put(self::KEY, [
            'name' => $name,
            'email' => $email,
            'accounts' => $accountIds,
            'checked_at' => now()->timestamp,
        ]);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    public static function isMember(Session $session): bool
    {
        return is_array($session->get(self::KEY));
    }

    public static function name(Session $session): ?string
    {
        return $session->get(self::KEY.'.name');
    }

    public static function email(Session $session): ?string
    {
        return $session->get(self::KEY.'.email');
    }

    /**
     * A member whose functions match no team account: greeted by name, never logged in.
     */
    public static function isGuest(Session $session): bool
    {
        return self::isMember($session) && self::accountIds($session) === [];
    }

    /**
     * @return list<int>
     */
    public static function accountIds(Session $session): array
    {
        return array_map('intval', $session->get(self::KEY.'.accounts', []));
    }

    public static function isStale(Session $session): bool
    {
        $checkedAt = $session->get(self::KEY.'.checked_at');

        return $checkedAt === null
            || now()->timestamp - $checkedAt > config('gouw.member_access_max_age') * 60;
    }

    public static function rememberCurrentAccount(Session $session, int $id): void
    {
        $session->put(self::PREFERRED_KEY, $id);
    }

    public static function pullPreferredAccount(Session $session): ?int
    {
        $id = $session->pull(self::PREFERRED_KEY);

        return $id === null ? null : (int) $id;
    }
}
