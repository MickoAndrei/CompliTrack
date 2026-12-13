<?php

namespace App\Services;

use App\Models\{Campus, IqaCluster, IqaClusterMembership, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Validator};
use MongoDB\BSON\ObjectId;

/** Explicit, one-time conversion of account assignments; never a runtime alias resolver. */
class ClusterAssignmentRegistration
{
    public function run(array $input, bool $apply = false): array
    {
        $data = Validator::make($input, [
            'sourceKey' => 'required|string|max:100', 'code' => 'required|string|max:50|regex:/^[A-Za-z0-9_-]+$/',
            'name' => 'required|string|max:200', 'campusId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'reference' => 'required|string|min:10|max:1000',
        ])->validate();
        abort_if(app(IqaClusterRegistry::class)->cluster($data['sourceKey']), 422, 'The source assignment is already registered.');
        $operation = function () use ($data, $apply) {
            $code = strtoupper(trim($data['code']));
            $clusterId = new ObjectId(substr(hash('sha256', 'iqa-cluster:'.$code), 0, 24));
            $membershipId = new ObjectId(substr(hash('sha256', 'account-cluster-registration:'.$clusterId.':'.$data['campusId']), 0, 24));
            $campus = Campus::where('isActive', true)->findOrFail(new ObjectId($data['campusId']));
            $cluster = IqaCluster::find($clusterId);
            $accounts = User::where('archiveCluster', $data['sourceKey'])->get();
            if ($cluster && $accounts->isEmpty() && $cluster->registrationSource === $data['sourceKey']
                && (string) $campus->iqaMembershipId === (string) $membershipId) {
                return ['applied' => false, 'alreadyRegistered' => true, 'clusterId' => (string) $clusterId, 'accounts' => []];
            }
            abort_if($cluster || IqaCluster::where('code', $code)->exists(), 409, 'The destination cluster already exists; no records were changed.');
            abort_if($accounts->isEmpty() || $accounts->contains(fn ($actor) => (int) $actor->roleId !== 1 || $actor->archiveResponsibility !== 'cluster_administrator'),
                422, 'This conversion requires existing ATL cluster assignments.');
            abort_if($campus->iqaMembershipId || IqaClusterMembership::where('subjectLevel', 'campus')->where('subjectId', $data['campusId'])->exists(),
                409, 'The campus already has a cluster relationship; review it in the registry.');
            $scope = app(OrganizationScope::class);
            $registry = app(IqaClusterRegistry::class);
            $covered = $scope->units()->get()->filter(fn ($unit) => $registry->subject('unit', $unit) === ['campus', $data['campusId']])
                ->map(fn ($unit) => (string) $unit->getKey())->sort()->values()->all();
            abort_if($covered === [], 422, 'The selected campus has no eligible units.');
            $before = $accounts->map(function ($actor) use ($covered, $scope) {
                $existing = array_map('strval', $scope->administrativeIds($actor)); sort($existing);
                abort_unless($existing === $covered, 422, 'The selected campus must exactly match existing assigned units; broader coverage requires an explicit registry change.');
                return ['id' => (string) $actor->getKey(), 'cluster' => $actor->archiveCluster,
                    'administrativeScopes' => $actor->administrativeScopes, 'unitIds' => $existing];
            })->all();
            $result = ['applied' => $apply, 'clusterId' => (string) $clusterId, 'clusterName' => $data['name'],
                'campusId' => $data['campusId'], 'campusName' => $campus->campusName, 'accounts' => $before, 'unitIds' => $covered];
            if (!$apply) { return $result; }
            $cluster = new IqaCluster(['code' => $code, 'name' => trim($data['name']), 'isActive' => true,
                'universityKey' => config('organization.universityKey'), 'sourceReference' => $data['reference'],
                'verificationStatus' => 'unverified', 'registrationSource' => $data['sourceKey']]);
            $cluster->setAttribute('_id', $clusterId); $cluster->save();
            $membership = new IqaClusterMembership(['subjectLevel' => 'campus', 'subjectId' => $data['campusId'],
                'clusterId' => (string) $clusterId, 'clusterName' => $cluster->name,
                'effectiveDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(), 'expirationDate' => null,
                'sourceReference' => $data['reference'], 'justification' => 'Explicit registration preserving the existing account coverage.',
                'verificationStatus' => 'unverified', 'recordedBy' => 'system:cluster-assignment-registration']);
            $membership->setAttribute('_id', $membershipId); $membership->save();
            $campus->update(['iqaMembershipId' => (string) $membershipId]);
            foreach ($accounts as $actor) {
                abort_unless(User::where('_id', $actor->getKey())->where('archiveCluster', $data['sourceKey'])
                    ->update(['archiveCluster' => (string) $clusterId, 'administrativeScopes' => []]) === 1, 409, 'The account assignment changed.');
            }
            app(AuditLogService::class)->record(Request::create('/maintenance/cluster-assignment-registration', 'POST'),
                'Registered existing ATL cluster assignments', 'cluster', $clusterId, details: ['before' => $before,
                    'campusId' => $data['campusId'], 'membershipId' => (string) $membershipId, 'sourceReference' => $data['reference']]);
            return $result;
        };
        return $apply ? DB::connection('mongodb')->transaction($operation) : $operation();
    }
}
