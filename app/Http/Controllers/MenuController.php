<?php

namespace App\Http\Controllers;

use App\Support\CafeSettings;
use Illuminate\Contracts\View\View;

class MenuController extends Controller
{
    public function index(CafeSettings $settings): View
    {
        return view('home', ['cafe' => $settings->all()]);
    }
}
