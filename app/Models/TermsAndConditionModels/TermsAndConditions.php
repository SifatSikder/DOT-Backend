<?php

namespace App\Models\TermsAndConditionModels;

use Jenssegers\Mongodb\Eloquent\Model;

class TermsAndConditions extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'terms_and_conditions';
    protected $fillable = ['termsAndConditions'];
}
