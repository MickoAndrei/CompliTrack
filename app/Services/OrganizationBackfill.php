<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Additive, journaled links only. Never renames, merges, or removes institutional records. */
class OrganizationBackfill
{
    public function run(bool $apply = false, bool $rollback = false): array
    {
        $db = DB::connection('mongodb')->getMongoDB();
        $result = ['database' => $db->getDatabaseName(), 'changes' => [], 'unresolved' => [], 'applied' => $apply];
        if ($rollback) {
            foreach ($db->organization_backfill_journal->find(['version' => 1, 'restored' => ['$ne' => true]]) as $entry) {
                $result['changes'][] = ['collection' => $entry['collection'], 'id' => (string) $entry['recordId'], 'field' => $entry['field'],
                    'action' => ($entry['existed'] ?? false) ? 'restore_previous_value_if_unchanged' : 'unset_if_unchanged'];
                if ($apply) {
                    $recovery = ($entry['existed'] ?? false) ? ['$set' => [$entry['field'] => $entry['before'] ?? null]] : ['$unset' => [$entry['field'] => '']];
                    $updated = $db->selectCollection($entry['collection'])->updateOne(['_id' => $entry['recordId'], $entry['field'] => $entry['after']], $recovery);
                    if ($updated->getModifiedCount()) { $db->organization_backfill_journal->updateOne(['_id' => $entry['_id']], ['$set' => ['restored' => true]]); }
                    else { $result['unresolved'][] = 'Changed or absent value preserved: '.$entry['_id']; }
                }
            }
            return $result;
        }
        $colleges = $db->colleges->find(['collegeCode' => config('organization.pilotCollegeCode'),
            'campusName' => ['$in' => config('organization.pilotCampusAliases')]])->toArray();
        if (count($colleges) !== 1) {
            $result['unresolved'][] = 'Expected one existing pilot college with a verified campus label. Resolve registry ownership before applying.';
            return $result;
        }
        $college = $colleges[0];
        $add = function ($collection, $record, $field, $value) use ($db, $apply, &$result) {
            if (isset($record[$field])) { return; }
            $result['changes'][] = ['collection' => $collection, 'id' => (string) $record['_id'], 'field' => $field, 'value' => (string) $value];
            if (!$apply) { return; }
            $key = sha1('v1|'.$collection.'|'.$record['_id'].'|'.$field);
            $existed = array_key_exists($field, (array) $record);
            $session = $db->getManager()->startSession();
            try {
                $session->startTransaction();
                $filter = ['_id' => $record['_id'], $field => $existed ? ['$eq' => null, '$exists' => true] : ['$exists' => false]];
                $updated = $db->selectCollection($collection)->updateOne($filter, ['$set' => [$field => $value]], ['session' => $session]);
                if ($updated->getModifiedCount() === 1) {
                    // The field and recovery record commit together; a concurrent writer's value is never journaled as ours.
                    $db->organization_backfill_journal->updateOne(['_id' => $key], ['$set' => ['version' => 1, 'collection' => $collection,
                        'recordId' => $record['_id'], 'field' => $field, 'existed' => $existed,
                        'before' => $record[$field] ?? null, 'after' => $value, 'restored' => false]], ['upsert' => true, 'session' => $session]);
                } else { $result['unresolved'][] = 'Concurrent change preserved: '.$collection.'/'.$record['_id'].'/'.$field; }
                $session->commitTransaction();
            } catch (\Throwable $exception) {
                if ($session->isInTransaction()) { $session->abortTransaction(); }
                throw $exception;
            } finally { $session->endSession(); }
        };
        $add('colleges', $college, 'pilotEnabled', true);
        $add('colleges', $college, 'universityKey', config('organization.universityKey'));
        $clusters = array_keys(array_filter(config('qms.clusterCampuses', []), fn ($names) => in_array($college['campusName'] ?? '', $names, true)));
        if (count($clusters) === 1) { $add('colleges', $college, 'clusterId', $clusters[0]); }
        $campuses = $db->campuses->find(['campusName' => ['$in' => config('organization.pilotCampusAliases')]])->toArray();
        if (count($campuses) === 1) {
            $campus = $campuses[0];
            $add('campuses', $campus, 'universityKey', config('organization.universityKey'));
            if (!isset($college['campusId'])) { $add('colleges', $college, 'campusId', $campus['_id']); }
            elseif ((string) $college['campusId'] !== (string) $campus['_id']) { $result['unresolved'][] = 'Existing college campusId differs; preserved for review.'; }
        } else { $result['unresolved'][] = 'Campus link not inferred: configure one existing campus through the registry and rerun.'; }
        foreach ($db->departments->find(['collegeId' => ['$in' => [$college['_id'], (string) $college['_id']]]]) as $unit) {
            if (isset($unit['campusName']) && !in_array($unit['campusName'], config('organization.pilotCampusAliases'), true)) {
                $result['unresolved'][] = 'Unit campus mismatch preserved: '.$unit['_id']; continue;
            }
            if (isset($college['campusId'])) { $add('departments', $unit, 'campusId', $college['campusId']); }
            elseif (count($campuses) === 1) { $add('departments', $unit, 'campusId', $campuses[0]['_id']); }
        }
        return $result;
    }
}
