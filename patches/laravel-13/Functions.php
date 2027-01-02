<?php

// What you check with these is known to be true afterwards.

/**
 * @param mixed $boolean
 * @param \Symfony\Component\HttpFoundation\Response|\Illuminate\Contracts\Support\Responsable|int $code
 * @param string $message
 *
 * @assert falsy $boolean
 */
function abort_if($boolean, $code, $message = '', array $headers = []): void
{
}

/**
 * @param mixed $boolean
 * @param \Symfony\Component\HttpFoundation\Response|\Illuminate\Contracts\Support\Responsable|int $code
 * @param string $message
 *
 * @assert truthy $boolean
 */
function abort_unless($boolean, $code, $message = '', array $headers = []): void
{
}

/**
 * @template TValue
 * @template TParams of mixed
 * @template TException of \Throwable
 * @template TExceptionValue of TException|class-string<TException>|string
 *
 * @param TValue $condition
 * @param \Closure(TParams): TExceptionValue|TExceptionValue $exception
 * @param TParams ...$parameters
 *
 * @return ($condition is true ? never : ($condition is non-empty-mixed ? never : TValue))
 *
 * @throws TException
 *
 * @assert falsy $condition
 */
function throw_if($condition, $exception = 'RuntimeException', ...$parameters)
{
}

/**
 * @template TValue
 * @template TParams of mixed
 * @template TException of \Throwable
 * @template TExceptionValue of TException|class-string<TException>|string
 *
 * @param TValue $condition
 * @param \Closure(TParams): TExceptionValue|TExceptionValue $exception
 * @param TParams ...$parameters
 *
 * @return ($condition is false ? never : ($condition is non-empty-mixed ? TValue : never))
 *
 * @throws TException
 *
 * @assert truthy $condition
 */
function throw_unless($condition, $exception = 'RuntimeException', ...$parameters)
{
}
