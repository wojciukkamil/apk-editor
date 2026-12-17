<?php

declare(strict_types=1);

namespace App\Apk\Model;

enum ApkVariant: string
{
    case SOBOL = 'SOBOL';
    case DIRECT = 'DIRECT';
    case SOBOL_RESIGNATION = 'SOBOL_RESIGNATION';
    case DIRECT_RESIGNATION = 'DIRECT_RESIGNATION';
}
