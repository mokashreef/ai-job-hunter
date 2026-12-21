<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Lang;
use App\Core\Request;

final class LocaleController extends Controller
{
    public function switch(Request $request, string $locale): never
    {
        $locale = preg_replace('/[^a-z]/', '', strtolower($locale)) ?: 'en';
        if (!array_key_exists($locale, Lang::available())) {
            $locale = 'en';
        }
        Lang::load($locale);
        $target = \App\Support\Url::safeLocalPath(
            is_string($request->input('redirect')) ? $request->input('redirect') : null,
            $this->safeBack(auth() !== null ? '/dashboard' : '/')
        );
        redirect($target);
    }
}
