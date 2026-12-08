<?php

declare(strict_types=1);

return in_array(getenv('SPORTV3_APP_ENV'), ['development', 'test'], true)
    && getenv('SPORTV3_ENABLE_TEST_STAFF') === '1';
