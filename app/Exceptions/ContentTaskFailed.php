<?php

namespace App\Exceptions;

use RuntimeException;

/** A writing job gave no usable text. The message is a key of admin.writer.error.*. */
class ContentTaskFailed extends RuntimeException {}
