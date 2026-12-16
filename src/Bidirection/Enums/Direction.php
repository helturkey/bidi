<?php

declare(strict_types=1);

namespace Hussein\Bidirection\Enums;

/** Paragraph embedding direction used by the Unicode Bidirectional Algorithm. */
enum Direction: string
{
    case AUTO = 'auto';
    case LTR = 'ltr';
    case RTL = 'rtl';
}
