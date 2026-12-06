<?php

namespace App\Processor;

/**
 * The uploaded file does not meet the rules of its media type. The message is shown to the user.
 */
final class InvalidMediaException extends \InvalidArgumentException
{
}
