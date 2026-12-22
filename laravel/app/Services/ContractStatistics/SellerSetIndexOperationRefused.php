<?php

namespace App\Services\ContractStatistics;

use RuntimeException;

/** A reversible index operation that stopped before it changed anything. The message is safe to print. */
class SellerSetIndexOperationRefused extends RuntimeException {}
