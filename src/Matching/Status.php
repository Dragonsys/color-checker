<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

enum Status: string
{
    case Have = 'have';
    case Close = 'close';
    case Missing = 'missing';
}
