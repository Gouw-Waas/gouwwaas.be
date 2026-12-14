<?php

namespace App\Auth;

/**
 * A person of the gouw or district staff as the Groepsadmin knows them, with their active functions.
 */
final readonly class StaffMember
{
    /**
     * @param  list<MemberFunction>  $functions
     */
    public function __construct(public string $firstName, public string $lastName, public array $functions) {}
}
