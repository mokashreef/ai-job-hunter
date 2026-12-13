<?php
declare(strict_types=1);

namespace App\Http\Controllers;

final class PageController extends Controller
{
    public function about(): void
    {
        $this->view('pages/about', [
            'title' => __('pages.about_title'),
            'meta_description' => __('pages.about_lead'),
        ]);
    }

    public function faq(): void
    {
        $this->view('pages/faq', [
            'title' => __('pages.faq_title'),
            'meta_description' => __('pages.faq_lead'),
        ]);
    }

    public function privacy(): void
    {
        $this->view('pages/privacy', [
            'title' => __('pages.privacy_title'),
            'meta_description' => __('pages.privacy_lead'),
        ]);
    }

    public function terms(): void
    {
        $this->view('pages/terms', [
            'title' => __('pages.terms_title'),
            'meta_description' => __('pages.terms_lead'),
        ]);
    }
}
