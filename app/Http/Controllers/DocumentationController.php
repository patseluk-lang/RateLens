<?php

namespace App\Http\Controllers;

class DocumentationController extends Controller
{
    public function __invoke()
    {
        return view('docs');
    }
}
