<?php

namespace App\Models;

use App\Support\PlanComercial;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Negocio extends Model
{
    /** @use HasFactory<\Database\Factories\NegocioFactory> */
    use HasFactory;

    protected $fillable = ['nombre', 'nit', 'ciudad', 'telefono', 'plazo_imt_dias'];

    protected function casts(): array
    {
        return [
            'plan' => PlanComercial::class,
            'plan_inicio' => 'immutable_date',
            'plan_fin' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $negocio) {
            $negocio->plan = PlanComercial::Piloto;
            $negocio->plan_inicio = today();
            $negocio->plan_fin = $negocio->plan_inicio->addDays(PlanComercial::DIAS_PILOTO - 1);
        });
    }

    public function planVigente(): bool
    {
        return today()->betweenIncluded($this->plan_inicio, $this->plan_fin);
    }

    public function avisoPlan(): ?string
    {
        if (! $this->planVigente()) {
            return 'Plan sin vigencia. Para registrar usuarios o vehículos, contacta a la administración de AutoNexo.';
        }

        return $this->plan_fin->lte(today()->addDays(7))
            ? 'Tu plan vence el '.$this->plan_fin->format('d/m/Y').'. Coordina la renovación con la administración de AutoNexo.'
            : null;
    }

    public function muestraAntiguedad(): bool
    {
        return $this->planVigente() && $this->plan->incluyeAntiguedad();
    }

    public function stock(): HasMany
    {
        return $this->hasMany(Vehiculo::class)->whereIn('estado', ['en_exhibicion', 'reservado']);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
