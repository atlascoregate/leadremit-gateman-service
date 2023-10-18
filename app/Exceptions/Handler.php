<?php

namespace App\Exceptions;

use Throwable;
use Illuminate\Http\Request;
use App\Traits\HttpResponseTrait;
use App\Exceptions\CustomException;
use Laravel\Passport\Exceptions\OAuthServerException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Handler extends ExceptionHandler
{
    use HttpResponseTrait;
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        CustomException::class
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {

        $this->reportable(function (Throwable $e) {
            // Integration::captureUnhandledException($e);
        });

        $this->renderable(function (CustomException $e, Request $request) {

            $message = $e->getMessage();

            $http_status_code = $e->getCode();

            return $this->error($message, $http_status_code);
        });


        $this->renderable(function (NotFoundHttpException $e, $request) {
            return $this->error("Resource not found", 404);
        });
    }
}
