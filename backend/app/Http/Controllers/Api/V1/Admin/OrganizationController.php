<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Support\CurrentOrganization;

class OrganizationController extends Controller
{
    public function show(CurrentOrganization $current): OrganizationResource
    {
        return new OrganizationResource($current->get());
    }
}
