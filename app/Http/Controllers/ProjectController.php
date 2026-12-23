<?php

namespace App\Http\Controllers;

use App\Actions\CreateProject;
use App\Http\Requests\CreateProjectRequest;
use App\Http\Resources\ProjectResource;

final class ProjectController
{
    public function store(CreateProjectRequest $request, CreateProject $create): ProjectResource
    {
        return new ProjectResource($create->handle($request->validated()));
    }
}
