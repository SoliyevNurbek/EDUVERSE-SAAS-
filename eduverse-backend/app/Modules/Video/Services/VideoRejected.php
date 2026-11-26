<?php

namespace App\Modules\Video\Services;

use RuntimeException;

/** Fayl qabul qilinmaydi (video emas, juda uzun va h.k.) — qayta urinish befoyda, xabar o'qituvchiga ko'rsatiladi. */
class VideoRejected extends RuntimeException {}
