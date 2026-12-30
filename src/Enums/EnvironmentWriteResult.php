<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Enums;

enum EnvironmentWriteResult
{
    case Written;
    case Unchanged;
    case NoEnvironment;
    case Declined;
}
