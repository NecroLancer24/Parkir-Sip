<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pemetaan Sensor ke Slot
    |--------------------------------------------------------------------------
    |
    | ESP32 mengirim status tiga sensor ultrasonik (s1, s2, s3). Setiap
    | sensor terikat ke satu nomor slot di denah. Bila urutan kabel sensor
    | berbeda dengan urutan slot, cukup tukar nilai di bawah ini.
    |
    | Contoh: bila sensor pertama (s1) sebenarnya berada di slot A-02,
    | ubah menjadi 's1' => 'A-02' lalu sesuaikan sensor lainnya.
    |
    */

    'sensor_slots' => [
        's1' => 'A-01',
        's2' => 'A-02',
        's3' => 'A-03',
    ],

];
