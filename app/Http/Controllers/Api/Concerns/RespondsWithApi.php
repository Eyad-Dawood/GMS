<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Enums\Http\HttpStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

trait RespondsWithApi
{
    /**
     * Return a resource wrapped in the standard data envelope.
     *
     * @template TResource of JsonResource
     *
     * @param  TResource  $resource
     */
    protected function respondData(JsonResource $resource, HttpStatus $status = HttpStatus::OK): JsonResponse
    {
        return response()->json([
            'data' => $resource,
        ], $status->value);
    }

    /**
     * Return a resource wrapped in the standard message and data envelope.
     *
     * @template TResource of JsonResource
     *
     * @param  TResource  $resource
     */
    protected function respondDataWithMessage(
        JsonResource $resource,
        string $message,
        HttpStatus $status = HttpStatus::OK,
    ): JsonResponse {
        return response()->json([
            'message' => $message,
            'data' => $resource,
        ], $status->value);
    }

    /**
     * Return a paginated resource collection preserving data, links, and meta.
     *
     * @template TCollection of ResourceCollection
     *
     * @param  TCollection  $collection
     */
    protected function respondPaginated(
        ResourceCollection $collection,
        HttpStatus $status = HttpStatus::OK,
        ?string $message = null,
    ): JsonResponse {
        if ($message !== null) {
            $collection->additional(['message' => $message]);
        }

        return $collection->response()->setStatusCode($status->value);
    }

    /**
     * Return a message-only JSON response.
     */
    protected function respondMessage(string $message, HttpStatus $status = HttpStatus::OK): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], $status->value);
    }
}
