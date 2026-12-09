<?php

namespace App\Auth;

/**
 * A function a member currently holds in a scouting group (group number + function name,
 * e.g. "Groepsleiding").
 */
final readonly class MemberFunction
{
    public function __construct(public string $group, public string $function) {}
}
