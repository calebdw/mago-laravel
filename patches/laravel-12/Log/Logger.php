<?php

namespace Psr\Log;

namespace Monolog;

namespace Illuminate\Log;

/**
 * @mixin \Illuminate\Log\LogManager
 * @mixin \Monolog\Logger
 */
class Logger implements \Psr\Log\LoggerInterface
{
}
