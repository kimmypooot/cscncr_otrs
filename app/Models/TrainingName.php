<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One title in the list the training form suggests.
 *
 * Trainings copy the title, so editing or deleting one here never changes a
 * training already created.
 */
class TrainingName extends Model
{
    protected $table = 'otrs_list_trainings';

    public $timestamps = false;
}
