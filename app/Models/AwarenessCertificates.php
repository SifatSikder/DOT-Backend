<?php
namespace App\Models;
use Jenssegers\Mongodb\Eloquent\Model as Eloquent;

class AwarenessCertificates extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'awareness_certificates';
    protected $guarded = [];
    protected $hidden = ['updated_at'];
    public $timestamps = true;
}