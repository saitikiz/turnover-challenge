<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * bc_total_turnovers bir view'dur: yalnızca okunur, kayıt casino ve spor tablolarına yazılır.
 */
class BcTotalTurnover extends Model
{
    public $table = 'bc_total_turnovers';

    protected $primaryKey = null;

    public $incrementing = false;

    protected $casts = [
        'casino_turnover' => 'decimal:2',
        'sport_turnover' => 'decimal:2',
        'turnover' => 'decimal:2',
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }
}
