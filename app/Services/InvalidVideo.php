<?php

namespace App\Services;

use RuntimeException;

/** The uploaded file is not a video we accept; the message is safe to show to the uploader. */
class InvalidVideo extends RuntimeException
{
}
