<?php

namespace App\Services\Loops;

use RuntimeException;

/**
 * TASK-1910 C1 — un transfert refuse, avec sa raison (cle de traduction
 * `loops.forward_<raison>`). Rien n'a ete ecrit.
 */
final class LoopMessageForwardRefused extends RuntimeException
{
    public const NOT_ALLOWED = 'not_allowed';

    public const TOO_MANY = 'too_many';

    public const NONE_SELECTED = 'none_selected';

    public const DUPLICATE = 'duplicate';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Loop message forward refused: '.$reason);
    }
}
