<?php

namespace App\Services;

use RuntimeException;

/** The uploaded file is not a 3D model we accept; the message is safe to show to the uploader. */
class InvalidModel extends RuntimeException
{
}
