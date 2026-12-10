<?php

namespace Modules\CRM\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Outside callers (curl, a website backend) often leave out "Accept: application/json"; without
 * it Laravel answers a validation error with a redirect. These endpoints always answer in JSON,
 * and every error body carries "success": false like the successful ones carry true.
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->getStatusCode() >= 400) {
            $data = $response->getData(true);
            if (is_array($data) && ! array_key_exists('success', $data)) {
                $response->setData(['success' => false] + $data);
            }
        }

        return $response;
    }
}
