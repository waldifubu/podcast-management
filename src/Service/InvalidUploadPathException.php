<?php

namespace App\Service;

/**
 * The folder that the client chose for an upload is not allowed. The message is shown to the user.
 */
final class InvalidUploadPathException extends \InvalidArgumentException
{
}
