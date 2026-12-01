<?php

namespace Webkul\Core\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as BaseHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends BaseHandler
{
    /**
     * MySQL driver codes which mean that the database itself can not be reached,
     * as opposed to a query that failed.
     *
     * @var array
     */
    protected $databaseUnavailableCodes = [
        1044, // Access denied for user to database
        1045, // Access denied for user
        1049, // Unknown database
        2002, // Connection refused
        2003, // Can't connect to server
        2006, // Server has gone away
        2013, // Lost connection during query
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        if (config('app.debug')) {
            return;
        }

        /**
         * Needs to be registered first. The other error pages use the theme layouts, which
         * query the database and would fail again while rendering the error.
         */
        $this->handleDatabaseUnavailable();

        $this->handleAuthenticationException();

        $this->handleHttpException();

        $this->handleValidationException();

        $this->handleServerException();
    }

    /**
     * Handle the exceptions raised when the database can not be reached.
     */
    protected function handleDatabaseUnavailable(): void
    {
        $this->renderable(function (Throwable $throwable, Request $request) {
            if (! $this->isDatabaseUnavailable($throwable)) {
                return null;
            }

            $headers = ['Retry-After' => 60];

            if ($request->wantsJson()) {
                return response()->json(['error' => 'Service Unavailable'], 503, $headers);
            }

            return response()->view('core::errors.database-unavailable', [], 503, $headers);
        });
    }

    /**
     * Check whether the exception, or any exception it wraps, is a database connection failure.
     */
    protected function isDatabaseUnavailable(Throwable $throwable): bool
    {
        for ($exception = $throwable; $exception; $exception = $exception->getPrevious()) {
            if (! $exception instanceof PDOException) {
                continue;
            }

            if (
                in_array($exception->getCode(), $this->databaseUnavailableCodes, true)
                || in_array($exception->errorInfo[1] ?? null, $this->databaseUnavailableCodes, true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle the authentication exception.
     */
    protected function handleAuthenticationException(): void
    {
        $this->renderable(function (AuthenticationException $exception, Request $request) {
            $namespace = $request->is(config('app.admin_url').'/*') ? 'admin' : 'shop';

            if ($request->wantsJson()) {
                return response()->json(['error' => trans("{$namespace}::app.errors.401.description")], 401);
            }

            if ($namespace !== 'admin') {
                return redirect()->guest(route('shop.customer.session.index'));
            }

            return redirect()->guest(route('admin.session.create'));
        });
    }

    /**
     * Handle the http exceptions.
     */
    protected function handleHttpException(): void
    {
        $this->renderable(function (HttpException $exception, Request $request) {
            $namespace = $request->is(config('app.admin_url').'/*') ? 'admin' : 'shop';

            $errorCode = in_array($exception->getStatusCode(), [401, 403, 404, 503])
                ? $exception->getStatusCode()
                : 500;

            if ($request->wantsJson()) {
                return response()->json([
                    'error' => trans("{$namespace}::app.errors.{$errorCode}.title"),
                    'description' => trans("{$namespace}::app.errors.{$errorCode}.description"),
                ], $errorCode);
            }

            $viewPath = "{$namespace}::errors.{$errorCode}";

            if (! view()->exists($viewPath)) {
                $viewPath = "{$namespace}::errors.index";
            }

            return response()->view($viewPath, compact('errorCode'), $errorCode);
        });
    }

    /**
     * Handle validation exceptions.
     */
    protected function handleValidationException(): void
    {
        $this->renderable(function (ValidationException $exception, Request $request) {
            return parent::convertValidationExceptionToResponse($exception, $request);
        });
    }

    /**
     * Handle the server exceptions.
     */
    protected function handleServerException(): void
    {
        $this->renderable(function (Throwable $throwable, Request $request) {
            $namespace = $request->is(config('app.admin_url').'/*') ? 'admin' : 'shop';

            $errorCode = 500;

            if ($request->wantsJson()) {
                return response()->json([
                    'error' => trans("{$namespace}::app.errors.{$errorCode}.title"),
                    'description' => trans("{$namespace}::app.shop.errors.{$errorCode}.description"),
                ], $errorCode);
            }

            $viewPath = "{$namespace}::errors.{$errorCode}";

            if (! view()->exists($viewPath)) {
                $viewPath = "{$namespace}::errors.index";
            }

            return response()->view($viewPath, compact('errorCode'), $errorCode);
        });
    }
}
