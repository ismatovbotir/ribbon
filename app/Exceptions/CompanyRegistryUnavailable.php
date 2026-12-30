<?php

namespace App\Exceptions;

use RuntimeException;

/** hippo.uz is not configured, can't be reached or refused the request. */
class CompanyRegistryUnavailable extends RuntimeException {}
