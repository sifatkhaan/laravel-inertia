<?php

namespace App\Services;

/** The payment company could not be reached or gave no clear answer. Never says why in detail: the address holds our key. */
class GatewayUnavailable extends \RuntimeException
{
}
