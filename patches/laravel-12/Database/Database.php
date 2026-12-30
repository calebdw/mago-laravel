<?php

namespace Illuminate\Database;

class Connection implements \Illuminate\Database\ConnectionInterface
{
}
interface ConnectionInterface
{
}
interface ConnectionResolverInterface
{
}
/**
 * @mixin \Illuminate\Database\Connection
 */
class DatabaseManager implements \Illuminate\Database\ConnectionResolverInterface
{
}
class QueryException extends \PDOException
{
}
class UniqueConstraintViolationException extends \Illuminate\Database\QueryException
{
}
