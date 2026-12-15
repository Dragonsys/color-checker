<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

enum GramsStatus: string
{
    case Enough = 'enough';
    case Short = 'short';
    case Unknown = 'unknown';
    /** There is no matching spool, so grams do not apply. */
    case NotApplicable = 'n/a';
}
