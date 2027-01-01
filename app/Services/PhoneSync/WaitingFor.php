<?php

namespace App\Services\PhoneSync;

/** The entry depends on an earlier one that has not reached the PC. */
class WaitingFor extends \RuntimeException
{
}
