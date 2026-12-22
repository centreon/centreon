<?php

namespace FixtureApp\Enums\Domain;

enum StatusEnum: string
{
    case Enabled = 'enabled';
}

enum PriorityEnum: int
{
    case High = 3;
}

enum ModeEnum
{
    case Replace;
}

namespace FixtureOther;

enum OtherEnum
{
    case One;
}
