<?php

namespace App\Http\Controllers;

use App\Traits\HttpResponseTrait;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests, HttpResponseTrait;

    public function __construct()
    {
        $this->middleware('api.logger');
    }
}
