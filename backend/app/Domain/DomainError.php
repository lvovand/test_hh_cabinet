<?php

namespace App\Domain;

/**
 * Ошибка бизнес-правила. Отдаётся покупателю как 422 с понятным текстом.
 */
class DomainError extends \RuntimeException {}
