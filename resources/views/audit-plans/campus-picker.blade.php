<x-audit-plan-selector label="Campuses" field="campusIds" :multiple="true" :required="true"
    options="data.campuses" value="selectedCampusIds" on-change="setCampuses($event.detail.value)" placeholder="Search registered campuses..." />
<p class="plan-note" role="status" x-show="!data.campuses.length" x-text="data.campusDiscoveryMessage"></p>
