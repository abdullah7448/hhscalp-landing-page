<?php

namespace App\Http\Controllers;

class PageController extends Controller
{
    public const PAGES = ['privacy' => 'প্রাইভেসি পলিসি', 'terms' => 'শর্তাবলি', 'refund' => 'রিফান্ড পলিসি'];

    public function show(string $page)
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        return view('pages.policy', ['title' => self::PAGES[$page], 'body' => (string) setting('policy.'.$page, ''), 'page' => $page]);
    }
}
