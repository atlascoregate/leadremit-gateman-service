<?php

namespace App\Http\Middleware;

use Closure;
use App\Utilities\Utility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ApiLogger
{
    protected $startTime;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->startTime = microtime(true);
        return $next($request);
    }


    /**
     * @param Request $request
     * @param $response
     * @return void
     */
    public function terminate(Request $request, $response)
    {
        if (!App::environment('testing')) {

            $data = $request->all();
            $data = Utility::stripSensitiveData($data);
            $endTime = microtime(true);
            $dataToLog  = 'Time: '   . gmdate("F j, Y, g:i a") . "\n";
            $dataToLog .= 'Duration: ' . number_format($endTime - LARAVEL_START, 3) . "\n";
            $dataToLog .= 'IP Address: ' . $request->header('X-Real-IP') . "\n";
            $dataToLog .= 'URL: '    . $request->path() . "\n";
            $dataToLog .= 'Token: '  . $request->header('Authorization') . "\n";
            $dataToLog .= 'Method: ' . $request->method() . "\n";
            $dataToLog .= 'Status: '    . $response->status() . "\n";
            $dataToLog .= 'Input: '  . json_encode($data) . "\n";
            $dataToLog .= 'Output: ' . $response->getContent() . "\n";
            if ($response->status() >= 200 && $response->status() <= 299) {
                Log::info($dataToLog);
            } elseif ($response->status() >= 400 && $response->status() <= 499) {
                Log::warning($dataToLog);
            } else {
                Log::error($dataToLog);
            }
        }
    }
}
