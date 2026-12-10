<?php

return [
    'return_window_days' => max(1, (int) env('ORDER_RETURN_WINDOW_DAYS', 7)),
];
