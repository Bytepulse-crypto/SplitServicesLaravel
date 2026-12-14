<?php

return [
    'name' => 'Split Services',
    'max_photo_size_mb' => (int) env('MAX_PHOTO_SIZE_MB', 5),
    'upload_dir' => env('UPLOAD_DIR', 'uploads'),
    'jwt_expires_in' => env('JWT_EXPIRES_IN', '7d'),
];
