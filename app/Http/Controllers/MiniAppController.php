<?php

namespace App\Http\Controllers;

use App\Enums\ProjectTheme;
use Illuminate\Contracts\View\View;

class MiniAppController extends Controller
{
    public function index(): View
    {
        return view('miniapp.index', [
            'themes' => ProjectTheme::cases(),
        ]);
    }
}
