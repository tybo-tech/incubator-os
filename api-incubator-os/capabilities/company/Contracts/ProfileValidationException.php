<?php
declare(strict_types=1);

/**
 * Raised when a profile or offering payload fails validation.
 *
 * Carries a FIELD-KEYED error map so the endpoint can answer with
 * ['error' => <summary>, 'errors' => ['field' => 'message', ...]] and the UI
 * can highlight the offending inputs instead of showing one opaque string.
 */
final class ProfileValidationException extends InvalidArgumentException
{
    /**
     * @param array<string,string> $errors field name => human-readable message
     */
    public function __construct(public readonly array $errors)
    {
        $parts = [];
        foreach ($errors as $field => $message) {
            $parts[] = $field . ': ' . $message;
        }
        parent::__construct('Validation failed - ' . implode('; ', $parts));
    }

    /**
     * @param array<string,string> $errors
     */
    public static function of(array $errors): self
    {
        return new self($errors);
    }
}
