<?php

declare(strict_types=1);

// One visitor in a separate process. Waits for a shared moment, books, and prints the status.
// Arguments: clinic ID, slug, service, practitioner, start, number, when to go

namespace SlotNorth\Tests;

require dirname(__DIR__, 2) . '/bootstrap.php';
require __DIR__ . '/Harness.php';
require __DIR__ . '/Fixtures.php';

[, $id, $slug, $service, $practitioner, $start, $number, $go] = $argv;
$browser = new Browser([], '203.0.113.' . $number);
$browser->get('/c/' . $slug);
$form = bookingForm(['service' => $service, 'prac' => $practitioner], (int) $start, ['email' => "visitor{$number}@example.com", 'last_name' => 'Visitor']);
time_sleep_until((float) $go);
$response = $browser->post('/c/' . $slug . '/book', $form);
echo $response->status, ' ', substr_count($response->body, 'button--outline" type="submit">'), "\n";
