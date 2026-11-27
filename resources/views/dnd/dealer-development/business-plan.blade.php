<section id="section-business-plan" data-dd-section="business-plan" class="dd-section-anchor"
    x-data="{
        versions: [], recipient: '', file: null, changes: '', finalFile: '',
        get latest() { return this.versions[this.versions.length - 1] },
        submitPlan() {
            if (!this.file || !this.recipient) return;
            this.versions.push({ recipient: this.recipient, file: this.file.name, status: 'Submitted', changes: '' });
            this.file = null;
            this.recipient = '';
            this.$refs.submission.reset();
        }
    }">
    <x-ui.panel title="Business Plan" subtitle="Record the copy sent and the distributor’s external decision. Preview changes reset on refresh.">
        <x-slot:icon><x-icons.file-text /></x-slot:icon>
        <form x-ref="submission" @submit.prevent="submitPlan()" x-show="!latest || latest.status === 'Revision requested'">
            <div class="dd-form-grid">
                <x-ui.field label="Receiving distributor" for="plan-recipient" :required="true">
                    <select class="ui-input" id="plan-recipient" x-model="recipient" required>
                        <option value="">Select distributor</option>
                        <option>Sample North Distributor</option><option>Sample South Distributor</option>
                    </select>
                </x-ui.field>
                <x-ui.field label="Exact plan copy sent" for="plan-copy" :required="true">
                    <input class="ui-input" id="plan-copy" type="file" required @change="file = $event.target.files[0]">
                </x-ui.field>
            </div>
            <div class="mt-4"><x-ui.button>Record submission</x-ui.button></div>
        </form>
        <ol aria-label="Submission history" class="space-y-3 mt-4" aria-live="polite">
            <template x-for="(version, index) in versions" :key="index">
                <li><strong x-text="'Version ' + (index + 1) + ' · ' + version.status"></strong>
                    <p x-text="version.recipient + ' · ' + version.file"></p>
                    <p x-show="version.changes" x-text="'Requested changes: ' + version.changes"></p>
                </li>
            </template>
        </ol>
        <div x-show="latest?.status === 'Submitted'" x-cloak class="mt-4">
            <x-ui.field label="Changes requested by distributor" for="plan-changes">
                <textarea class="ui-textarea" id="plan-changes" x-model="changes"></textarea>
            </x-ui.field>
            <div class="flex flex-wrap gap-2 mt-4">
                <x-ui.button type="button" variant="secondary" x-bind:disabled="!changes.trim()"
                    @click="latest.changes = changes.trim(); latest.status = 'Revision requested'; changes = ''">Record revision request</x-ui.button>
                <x-ui.button type="button" @click="latest.status = 'Approved by distributor'; changes = ''">Record distributor approval</x-ui.button>
            </div>
        </div>
        <div x-show="latest?.status === 'Approved by distributor'" x-cloak class="mt-4">
            <p role="status" x-text="finalFile ? 'Final plan: ' + finalFile : 'Final plan copy pending'"></p>
            <div x-show="!finalFile" class="space-y-3 mt-4">
                <x-ui.button type="button" variant="secondary" @click="finalFile = latest.file">Use approved submitted copy as final</x-ui.button>
                <x-ui.field label="Or attach the approved final copy" for="plan-final">
                    <input class="ui-input" id="plan-final" type="file" @change="finalFile = $event.target.files[0]?.name || ''">
                </x-ui.field>
            </div>
        </div>
    </x-ui.panel>
</section>
