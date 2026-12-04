<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Traits\HasActivityLog;
use App\Models\Stop; // Added for relationship

class Manifest extends Model
{
    use \App\Models\Traits\HasActiveState;

    public function activeModule(): string
    {
        return 'manifests';
    }

    use HasFactory, HasActivityLog;

    protected string $activityLabel = 'manifest';

    protected $fillable = [
        'company_id',
        'code',
        'status',
        'start_date',
        'previous_stop',
        'next_stop',
        'freight',
        'draft',
        'manifest_document'
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // Relationship to orders (via stops, so we capture any order that has stops on this manifest)
    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_stops', 'manifest_id', 'order_id')->distinct();
    }

    // Orders assigned directly via orders.manifest_id (legacy/simple attach path) —
    // kept alongside orders() since some data/tests still use this path directly.
    public function directOrders()
    {
        return $this->hasMany(Order::class, 'manifest_id');
    }

    // Many-to-many relationship with drivers through manifest_drivers
    public function drivers()
    {
        return $this->belongsToMany(User::class, 'manifest_drivers', 'manifest_id', 'driver_id');
    }

    // Many-to-many relationship with carriers through manifest_carriers  
    public function carriers()
    {
        return $this->belongsToMany(Carrier::class, 'manifest_carriers');
    }

    // Many-to-many relationship with equipment through manifest_equipment
    public function equipments()
    {
        return $this->belongsToMany(Equipment::class, 'manifest_equipment');
    }

    // Relationship to stops
    public function stops()
    {
        return $this->hasMany(Stop::class);
    }
    
    // Add relationships for cost estimates
    public function costEstimates()
    {
        return $this->hasMany(CostEstimate::class);
    }
    
    // Add relationships for manifest equipment
    public function manifestEquipment()
    {
        return $this->hasMany(ManifestEquipment::class);
    }
    
    // Add relationships for manifest drivers
    public function manifestDrivers()
    {
        return $this->hasMany(ManifestDriver::class);
    }
    // Relationship to order stops
    public function orderStops()
    {
        // See Order::stops() - same table, scoped by manifest_id instead of
        // order_id; both need the same explicit order so a manifest's stop
        // list always matches the sequence the order was quoted in.
        return $this->hasMany(OrderStop::class)->orderBy('sequence_number');
    }
}
