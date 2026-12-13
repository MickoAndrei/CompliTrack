<section class="um-iqa-designations" x-show="[1,2].includes(Number(details.roleId))">
    <h3>IQA team designation and coverage</h3>
    <p>Home affiliation: <strong x-text="details.homeAffiliation || details.departmentName || 'Not recorded'"></strong>. Home affiliation does not establish audit team membership.</p>
    <p>ICT may record source metadata. Verification by the institution remains unavailable here; recording a cluster, scope or reference grants no authority.</p>
    <p x-show="!(details.iqaDesignations || []).length">No IQA team designation records.</p>
    <ol class="um-iqa-history"><template x-for="record in details.iqaDesignations || []" :key="record._id || record.id"><li>
        <strong x-text="record.clusterName || 'Cluster not recorded'"></strong><span x-text="record.responsibility + ' · ' + record.verificationStatus"></span>
        <span x-text="record.referenceNumber + ' · ' + record.title"></span><span x-text="record.effectiveDate + ' to ' + (record.expirationDate || 'no recorded expiry')"></span>
        <span x-text="(record.authorizedScopes || []).map(scope=>scopeLabel(scope)).join(', ')"></span>
        <span x-show="record.crossClusterIds?.length" x-text="'Cross-cluster coverage: ' + (record.crossClusterIds || []).map(id=>options.clusters?.find(c=>c.id===id)?.name || 'Unavailable cluster').join(', ') + ' · ' + (record.crossClusterReference || 'Reference not recorded')"></span>
    </li></template></ol>
    <p role="status" x-show="designationNotice" x-text="designationNotice"></p>
    <button type="button" class="um-secondary" @click="openDesignation()" x-show="!designationForm">Record designation metadata</button>
    <template x-if="designationForm"><form class="um-designation-form" @submit.prevent="recordDesignation()">
        <fieldset :disabled="designationSaving"><legend>Unverified designation metadata</legend>
            <p class="um-error" role="alert" x-show="designationError" x-text="designationError"></p>
            <div class="um-fields">
                <x-audit-plan-selector label="IQA Cluster" options="designationClusterOptions()" value="designationForm.clusterId" on-change="designationForm.clusterId=$event.detail.value" :required="true" field="designationCluster" />
                <x-audit-plan-selector label="Campus / unit coverage" options="designationUnitOptions()" value="designationForm.unitIds" on-change="designationForm.unitIds=$event.detail.value" :multiple="true" :required="true" field="designationCoverage" />
                <x-audit-plan-selector label="Issuing organization (authority unverified)" options="designationIssuerOptions()" value="designationForm.issuer" on-change="designationForm.issuer=$event.detail.value" :required="true" field="designationIssuer" />
                <x-audit-plan-selector label="Explicit cross-cluster exception coverage" options="designationClusterOptions().filter(c=>c.id!==designationForm.clusterId)" value="designationForm.crossClusterIds" on-change="designationForm.crossClusterIds=$event.detail.value" :multiple="true" field="designationExceptions" />
                <label>Cross-cluster source reference<input x-model="designationForm.crossClusterReference" :required="designationForm.crossClusterIds.length>0" maxlength="1000"></label>
                <label>Designation reference number<input x-model="designationForm.referenceNumber" required maxlength="100"></label>
                <label>Designation title<input x-model="designationForm.title" required maxlength="255"></label>
                <label>Referenced document ID<input x-model="designationForm.documentId" required pattern="[a-fA-F0-9]{24}" maxlength="24"></label>
                <label>Exact revision ID<input x-model="designationForm.revisionId" required pattern="[a-fA-F0-9]{24}" maxlength="24"></label>
                <label>Effective date<input type="date" x-model="designationForm.effectiveDate" required></label>
                <label>Expiration date (optional)<input type="date" x-model="designationForm.expirationDate" :min="designationForm.effectiveDate || null"></label>
            </div>
            <p>Document and revision IDs are recorded assertions. This form does not verify confidential document identity, signature or issuer authority.</p>
            <div class="um-designation-actions"><button class="um-secondary" type="button" @click="designationForm=null">Cancel metadata entry</button><button class="um-primary" type="submit" x-text="designationSaving ? 'Recording…' : 'Record as unverified'"></button></div>
        </fieldset>
    </form></template>
</section>
