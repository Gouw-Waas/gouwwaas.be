<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A function name (within the team account's group, e.g. "Groepsleiding") whose holders may
 * log into the account.
 */
#[Fillable(['function_name'])]
class AccountFunction extends Model
{
    /** A name as it is stored: trimmed, with runs of whitespace as one space. */
    public static function tidy(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** What two names are compared on: tidied and in lower case, so "groepsleiding " matches "Groepsleiding". */
    public static function matchKey(string $name): string
    {
        return mb_strtolower(self::tidy($name));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
