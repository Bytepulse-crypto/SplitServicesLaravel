<?php

namespace App\Support;

class JobStatus
{
    public const NEW = 'NEW';

    public const ASSIGNED = 'ASSIGNED';

    public const IN_PROGRESS = 'IN_PROGRESS';

    public const DONE = 'DONE';

    public const ALL = [
        self::NEW,
        self::ASSIGNED,
        self::IN_PROGRESS,
        self::DONE,
    ];

    public const TECHNICIAN_TRANSITIONS = [
        self::ASSIGNED => self::IN_PROGRESS,
        self::IN_PROGRESS => self::DONE,
    ];
}
