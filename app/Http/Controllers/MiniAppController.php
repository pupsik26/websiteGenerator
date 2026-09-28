<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class MiniAppController extends Controller
{
    public function index()
    {
        // Отдаем представление с формой
        return view('miniapp.index');
    }
}
