<fieldset class="or-membership-fields" :disabled="busy">
    <legend>IQA Cluster assignment</legend>
    <x-audit-plan-selector label="IQA Cluster (optional)" options="clusterOptions" value="membership.clusterId"
        on-change="changeMembership($event.detail.value)" :clearable="true" field="registryCluster" />
    @if(config('organization.institutionalGovernanceEnabled'))
    <p>Leave unknown assignments unassigned. New records remain unverified and do not grant additional audit authority.</p>
    <details class="or-membership-advanced">
        <summary>Advanced / verification details</summary>
        <p>Recording time is saved automatically. Enter institutional dates only when supported by the source; leave unknown dates blank.</p>
        <div class="or-form-grid">
            <label>Institutional source reference (optional)<input x-model="membership.sourceReference" maxlength="1000"></label>
            <label>Institutional effective date (optional)<input type="date" x-model="membership.effectiveDate"></label>
            <label>Expiration date (optional)<input type="date" x-model="membership.expirationDate" :min="membership.effectiveDate || null"></label>
        </div>
        <p>New or changed details are recorded as unverified. Existing verified relationships remain in history and continue to enforce authorization restrictions.</p>
        @if($editing)
        <p>Saved verification status: <strong x-text="selectedDetail?.iqaCluster?.recorded?.verificationStatus || 'Not recorded'"></strong></p>
        @endif
    </details>
    @if($editing)
    <section class="or-membership-review" x-show="membershipNeedsConfirmation" x-cloak aria-label="Confirm relationship change">
        <h3>Review relationship change</h3>
        <p x-text="`${membershipImpact?.affectedAccounts ?? 0} dependent accounts and ${membershipImpact?.dependentOrganizations ?? 0} active child organizations were found.`"></p>
        <p>Confirm this recorded change. Verified authorization and saved audit history remain unchanged; editable drafts are revalidated before submission.</p>
        <label><span class="or-field-label">Reason for change <span class="or-required" aria-hidden="true">*</span></span><textarea x-ref="membershipJustification" x-model="membership.justification" :required="membershipNeedsConfirmation" minlength="10" maxlength="1000"></textarea></label>
    </section>
    @endif
    @else
    <p>This assignment is used by accounts assigned to the selected cluster. Leave it empty if the organization has no cluster.</p>
    @endif
</fieldset>
