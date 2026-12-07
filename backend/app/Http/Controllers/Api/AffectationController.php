<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\AffectationRequest;
use App\Http\Resources\AffectationResource;
use App\Models\Affectation;

class AffectationController extends CrudController
{
    protected string $model = Affectation::class;
    protected string $requestClass = AffectationRequest::class;
    protected string $resourceClass = AffectationResource::class;
    protected array $relations = ['enseignant.user', 'module.filiere', 'module.semestre', 'anneeUniversitaire'];
    protected array $blockingRelations = ['examens'];
    protected array $searchable = ['module.nom', 'module.code', 'enseignant.user.nom', 'enseignant.user.prenom'];
    protected array $sortables = ['id', 'created_at'];

    public function destroy(int $id)
    {
        $affectation = Affectation::findOrFail($id);
        $this->verifierSuppression('examens', $affectation->examens()->count(), 'examens');

        return parent::destroy($id);
    }
}
