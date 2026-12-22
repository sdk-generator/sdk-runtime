<?php
declare(strict_types=1);

namespace SDKRuntime;

use Psr\Http\Message\ResponseInterface;
use SDKClient\Exceptions\ExceptionContext;

final class ApiException extends \UnexpectedValueException implements \JsonSerializable
{
    use ExceptionContext {
        logContext as jsonSerialize;
    }

    public function __construct(
        string $message,
        public readonly ResponseInterface $response,
        public readonly mixed $error = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $response->getStatusCode(), $previous);
    }
}
