<?php

declare(strict_types=1);

namespace Autotouch\Exception;

/**
 * Thrown when the Autotouch API rejects a request due to invalid input (HTTP 400 or 422).
 */
class ValidationException extends ApiException
{
}
