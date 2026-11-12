<?php

// Analysed by TypesTest, never run: each line marked ERROR must be a PHPStan
// error, proving the generated PHPDoc shapes keep the client strictly typed.

declare(strict_types=1);

function misuse(Lekkin\Sdk\Lekkin $lekkin): string
{
    $lekkin->bookFacility('club', 'pitch', ['onDate' => '2026-10-12']); // ERROR: body is missing startsAt and endsAt
    $lekkin->setAvailability('club', 'fixture', 'person', ['status' => 'perhaps']); // ERROR: not an availability status
    $lekkin->putResult('club', 'fixture', ['homeScore' => 0, 'awayScore' => 0, 'awardedTo' => 'nobody']); // ERROR: a walkover is awarded to a side
    $club = $lekkin->getClub('club');

    return $club['secretary']; // ERROR: not a field of a club
}

function fine(Lekkin\Sdk\Lekkin $lekkin): string
{
    $lekkin->bookFacility('club', 'pitch', ['onDate' => '2026-10-12', 'startsAt' => '18:30', 'endsAt' => '19:30']);
    $lekkin->setAvailability('club', 'fixture', 'person', ['status' => 'maybe']);
    $lekkin->putResult('club', 'fixture', ['homeScore' => 24, 'awayScore' => 17, 'homeTries' => 4, 'awayTries' => 2]);

    return $lekkin->getClub('club')['name'];
}
