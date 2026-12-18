<?php

namespace App\Support;

/**
 * How many times a transaction runs in all when the database reports a deadlock or a lost lock, passed as DB::transaction()'s second argument. Laravel runs the whole closure again, so a closure given this must be safe to run twice: it reads again, under its locks, the rows it changes, keeps no counts by reference, and sends nothing until after the commit. Laravel only retries the outermost transaction, so a nested one gains nothing from it.
 */
final class Deadlocks
{
    public const RETRIES = 3;
}
