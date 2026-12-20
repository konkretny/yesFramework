<?php

declare(strict_types=1);

namespace yesFramework\Core\Classes;

/**
 * Special parameter values understood by Db::transaction().
 * An enum, not a string, so no value typed by a user can ever be mistaken for it.
 */
enum DbPlaceholder
{
    /** Replaced with the ID produced by the previous query in the same transaction */
    case LastId;
}
