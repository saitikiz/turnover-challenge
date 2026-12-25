<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BcCasinoTurnover extends Model
{
    use HasFactory, SoftDeletes;

    public $table = 'bc_casino_turnovers';

    protected $casts = [
        'turnover' => 'decimal:2',
    ];

    protected $fillable = [
        'event_id',
        'player_id',
        'name',
        'username',
        'turnover',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }
}
