<?php

declare(strict_types=1);

// Front controller. Everything else lives in the private folder beside public_html.

require dirname(__DIR__) . '/slotnorth/bootstrap.php';

SlotNorth\Core\Web::serve(dirname(__DIR__) . '/slotnorth');
