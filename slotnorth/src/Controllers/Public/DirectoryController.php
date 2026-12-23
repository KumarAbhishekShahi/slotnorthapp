<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** A clinic directory with invented clinics. Demo mode only. */
final class DirectoryController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $all = $this->app->demoExtras()->directory();
        $service = $request->queryText('service');
        $language = $request->queryText('language');
        $found = array_values(array_filter($all, static fn (array $one) => ($service === '' || in_array($service, $one['services'], true)) && ($language === '' || in_array($language, $one['languages'], true))));
        $languages = array_values(array_unique(array_merge(...array_column($all, 'languages'))));

        return $this->page($request, 'demo/directory', [
            'title' => $this->t($request, 'directory.title'), 'clinics' => $found, 'service' => $service, 'language' => $language,
            'services' => ['physio', 'massage', 'chiro', 'counselling'], 'languages' => array_combine($languages, $languages),
        ]);
    }
}
