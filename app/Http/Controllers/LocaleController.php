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
        $target = $request->input('redirect');
        if (!is_string($target) || $target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//')) {
            $target = $this->safeBack(auth() !== null ? '/dashboard' : '/');
        }
        redirect($target);
    }
}
