<?php

namespace Illuminate\Contracts\Container;

/** */
interface Container extends \Psr\Container\ContainerInterface
{
}
namespace Illuminate\Contracts\Foundation;

interface Application extends \Illuminate\Contracts\Container\Container
{
}
