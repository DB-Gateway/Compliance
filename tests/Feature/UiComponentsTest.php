<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class UiComponentsTest extends TestCase
{
    public function test_dropdown_menu_renders_native_popover_and_slot_content(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.dropdown-menu id="row-actions" label="Row actions" variant="primary" size="md" align="start" menu-class="custom-menu">
                <button type="button" class="ui-dropdown-item">Edit</button>
                <button type="button" class="ui-dropdown-item">Archive</button>
            </x-ui.dropdown-menu>
        BLADE);

        $this->assertStringContainsString('class="ui-dropdown-menu"', $html);
        $this->assertStringContainsString('popovertarget="row-actions"', $html);
        $this->assertStringContainsString('ui-btn ui-btn-primary ui-btn-md ui-dropdown-trigger', $html);
        $this->assertStringContainsString('<span class="ui-btn-label">Row actions</span>', $html);
        $this->assertStringContainsString('ui-dropdown-chevron', $html);
        $this->assertStringContainsString('id="row-actions"', $html);
        $this->assertStringContainsString('popover="auto"', $html);
        $this->assertStringContainsString('data-ui-dropdown-panel', $html);
        $this->assertStringContainsString('ui-dropdown-panel ui-dropdown-align-start custom-menu', $html);
        $this->assertStringContainsString('Edit', $html);
        $this->assertStringContainsString('Archive', $html);
        $this->assertStringNotContainsString('role="menu"', $html);
        $this->assertStringNotContainsString('aria-haspopup="menu"', $html);

        $iconOnlyHtml = Blade::render(<<<'BLADE'
            <x-ui.dropdown-menu id="more-actions" label="More options" :icon-only="true">
                <x-slot:icon><svg></svg></x-slot:icon>
                <a href="#view" class="ui-dropdown-item">View</a>
            </x-ui.dropdown-menu>
        BLADE);

        $this->assertStringContainsString('ui-btn-icon-only', $iconOnlyHtml);
        $this->assertStringContainsString('aria-label="More options"', $iconOnlyHtml);
        $this->assertStringContainsString('ui-dropdown-align-end', $iconOnlyHtml);
        $this->assertStringNotContainsString('ui-btn-label', $iconOnlyHtml);
        $this->assertStringNotContainsString('ui-dropdown-chevron', $iconOnlyHtml);
    }

    public function test_tabs_renders_tablist_roles_roving_tabindex_and_panels(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.tabs
                id="settings-tabs"
                label="Settings sections"
                variant="pill"
                :tabs="[
                    ['id' => 'tab-general', 'label' => 'General', 'selected' => true, 'panelId' => 'panel-general', 'badge' => '3'],
                    ['id' => 'tab-security', 'label' => 'Security', 'selected' => false, 'panelId' => 'panel-security', 'disabled' => true],
                ]"
            >
                <div id="panel-general" role="tabpanel" aria-labelledby="tab-general">General content</div>
            </x-ui.tabs>
        BLADE);

        $this->assertStringContainsString('id="settings-tabs"', $html);
        $this->assertStringContainsString('ui-tabs ui-tabs-pill', $html);
        $this->assertStringContainsString('data-ui-tabs', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('aria-label="Settings sections"', $html);
        $this->assertStringContainsString('data-ui-tablist', $html);
        $this->assertStringContainsString('id="tab-general"', $html);
        $this->assertStringContainsString('role="tab"', $html);
        $this->assertStringContainsString('aria-selected="true"', $html);
        $this->assertStringContainsString('tabindex="0"', $html);
        $this->assertStringContainsString('data-ui-tab-panel="panel-general"', $html);
        $this->assertStringContainsString('<span class="ui-tab-badge">3</span>', $html);
        $this->assertStringContainsString('id="tab-security"', $html);
        $this->assertStringContainsString('aria-selected="false"', $html);
        $this->assertStringContainsString('tabindex="-1"', $html);
        $this->assertStringContainsString('disabled', $html);
        $this->assertStringContainsString('class="ui-tab-panels"', $html);
        $this->assertStringContainsString('General content', $html);
    }

    public function test_checkbox_renders_accessible_label_hint_and_error_associations(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.checkbox
                id="accept-terms"
                name="accept_terms"
                value="yes"
                hint="Required to continue."
                error="You must accept the terms."
                :checked="true"
                :disabled="true"
                :required="true"
                :inline="true"
            >
                I agree to the terms
            </x-ui.checkbox>
        BLADE);

        $this->assertStringContainsString('ui-checkbox-field ui-checkbox-inline is-disabled', $html);
        $this->assertStringContainsString('for="accept-terms"', $html);
        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('id="accept-terms"', $html);
        $this->assertStringContainsString('name="accept_terms"', $html);
        $this->assertStringContainsString('value="yes"', $html);
        $this->assertStringContainsString('checked', $html);
        $this->assertStringContainsString('disabled', $html);
        $this->assertStringContainsString('required', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="accept-terms-hint accept-terms-error"', $html);
        $this->assertStringContainsString('I agree to the terms', $html);
        $this->assertStringContainsString('ui-field-required', $html);
        $this->assertStringContainsString('id="accept-terms-hint"', $html);
        $this->assertStringContainsString('Required to continue.', $html);
        $this->assertStringContainsString('id="accept-terms-error"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('You must accept the terms.', $html);
    }

    public function test_dialog_renders_drawer_variant_and_preserves_default_modal(): void
    {
        $drawerByProp = Blade::render(<<<'BLADE'
            <x-ui.dialog id="filter-drawer" title="Filters" size="lg" :drawer="true">
                <p>Filter body</p>
                <x-slot:footer>
                    <button type="button">Apply</button>
                </x-slot:footer>
            </x-ui.dialog>
        BLADE);

        $this->assertStringContainsString('ui-dialog ui-dialog-lg ui-dialog-drawer', $drawerByProp);
        $this->assertStringContainsString('data-dialog-close', $drawerByProp);
        $this->assertStringContainsString('ui-dialog-footer', $drawerByProp);

        $drawerByVariant = Blade::render(<<<'BLADE'
            <x-ui.dialog id="detail-drawer" title="Details" variant="drawer">
                <p>Detail body</p>
            </x-ui.dialog>
        BLADE);

        $this->assertStringContainsString('ui-dialog ui-dialog-md ui-dialog-drawer', $drawerByVariant);

        $defaultModal = Blade::render(<<<'BLADE'
            <x-ui.dialog id="confirm-modal" title="Confirm">
                <p>Modal body</p>
            </x-ui.dialog>
        BLADE);

        $this->assertStringContainsString('ui-dialog ui-dialog-md', $defaultModal);
        $this->assertStringNotContainsString('ui-dialog-drawer', $defaultModal);
    }

    public function test_dealer_overview_renders_title_chips_company_location_and_actions(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.dealer-overview
                title="Acme Motors"
                heading-tag="h2"
                reference="DND-001"
                classification="3S Dealership"
                company="Acme Corp"
                location="123 Main St"
            >
                <x-slot:actions><a href="#permits">Permits</a></x-slot:actions>
            </x-ui.dealer-overview>
        BLADE);

        $this->assertStringContainsString('dr-overview pl-dealer-overview', $html);
        $this->assertStringContainsString('<h2 class="pl-overview-title">Acme Motors</h2>', $html);
        $this->assertStringContainsString('DND-001', $html);
        $this->assertStringContainsString('3S Dealership', $html);
        $this->assertStringContainsString('Acme Corp', $html);
        $this->assertStringContainsString('123 Main St', $html);
        $this->assertStringContainsString('Permits', $html);
    }

    public function test_activity_toolbar_renders_tabs_counts_and_view_all(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.activity-toolbar
                title="Recent Activity"
                :tabs="[
                    ['key' => 'all', 'label' => 'All', 'href' => '#all', 'active' => true, 'count' => 5],
                    ['key' => 'pending', 'label' => 'Pending', 'href' => '#pending', 'active' => false, 'count' => 2],
                ]"
                view-all-url="#view-all"
            />
        BLADE);

        $this->assertStringContainsString('branch-activity-heading', $html);
        $this->assertStringContainsString('<h2>Recent Activity</h2>', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('All (5)', $html);
        $this->assertStringContainsString('Pending (2)', $html);
        $this->assertStringContainsString('View All Activity', $html);
    }

    public function test_lifecycle_rail_renders_progressbar_summary_and_items(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.lifecycle-rail
                title="Compliance checklist"
                title-id="permit-checklist-title"
                :completed="2"
                :total="4"
                :percent="50"
                summary-noun="prerequisites ready"
            >
                <li class="pl-lifecycle-item">Step 1</li>
            </x-ui.lifecycle-rail>
        BLADE);

        $this->assertStringContainsString('pl-lifecycle-rail', $html);
        $this->assertStringContainsString('aria-labelledby="permit-checklist-title"', $html);
        $this->assertStringContainsString('role="progressbar"', $html);
        $this->assertStringContainsString('aria-valuenow="50"', $html);
        $this->assertStringContainsString('2', $html);
        $this->assertStringContainsString('of 4 prerequisites ready', $html);
        $this->assertStringContainsString('Step 1', $html);
    }

    public function test_resizable_workspace_renders_main_divider_and_rail(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.resizable-workspace storage-key="test:1" main-id="test-main" divider-label="Resize test panels">
                <div>Main content</div>
                <x-slot:rail><aside>Rail content</aside></x-slot:rail>
            </x-ui.resizable-workspace>
        BLADE);

        $this->assertStringContainsString('pl-permits-workspace pl-resizable-workspace', $html);
        $this->assertStringContainsString('data-panel-width-key="test:1"', $html);
        $this->assertStringContainsString('id="test-main"', $html);
        $this->assertStringContainsString('role="separator"', $html);
        $this->assertStringContainsString('aria-controls="test-main"', $html);
        $this->assertStringContainsString('Rail content', $html);
    }

    public function test_empty_state_and_table_empty_state_render_correctly(): void
    {
        $empty = Blade::render(<<<'BLADE'
            <x-ui.empty-state title="No records" description="Try another filter." icon="bell" action-label="Reset" action-href="/reset" />
        BLADE);

        $this->assertStringContainsString('ui-empty-state', $empty);
        $this->assertStringContainsString('No records', $empty);
        $this->assertStringContainsString('Try another filter.', $empty);
        $this->assertStringContainsString('Reset', $empty);

        $tableEmpty = Blade::render(<<<'BLADE'
            <x-ui.table-empty-state :colspan="4" title="Nothing here" />
        BLADE);

        $this->assertStringContainsString('<td colspan="4"', $tableEmpty);
        $this->assertStringContainsString('Nothing here', $tableEmpty);
    }

    public function test_flash_alerts_and_form_errors_render_session_and_bag_messages(): void
    {
        session()->flash('success', 'Saved successfully.');
        session()->flash('warning', 'Check expiry.');

        $flashHtml = Blade::render('<x-ui.flash-alerts :dismissible="true" />');
        $this->assertStringContainsString('Saved successfully.', $flashHtml);
        $this->assertStringContainsString('Check expiry.', $flashHtml);

        $bag = new ViewErrorBag();
        $bag->put('custom', new MessageBag(['Field is required.']));
        view()->share('errors', $bag);

        $errorHtml = Blade::render('<x-ui.form-errors bag="custom" title="Validation failed" />');
        $this->assertStringContainsString('Validation failed', $errorHtml);
        $this->assertStringContainsString('Field is required.', $errorHtml);
    }

    public function test_feedback_toast_and_document_preview_dialog_render_markup(): void
    {
        $toastHtml = Blade::render('<x-ui.feedback-toast source="pageToast" />');
        $this->assertStringContainsString('pageToast', $toastHtml);
        $this->assertStringContainsString('role="progressbar"', $toastHtml);

        $previewHtml = Blade::render('<x-ui.document-preview-dialog :preview-only="true" />');
        $this->assertStringContainsString('id="viewCurrentFileDialog"', $previewHtml);
        $this->assertStringContainsString('companyDocumentPreview', $previewHtml);
        $this->assertStringContainsString('Close', $previewHtml);
        $this->assertStringNotContainsString('downloadUploadedFile()', $previewHtml);
    }

    public function test_date_range_filter_renders_select_edit_button_and_teleported_dialog(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.date-range-filter
                id="updated-filter"
                name="updated"
                label="Last Updated"
                :options="['7d' => 'Last 7 days', 'custom' => 'Custom range']"
                value="custom"
                from="2026-01-01"
                to="2026-01-31"
            />
        BLADE);

        $this->assertStringContainsString('directoryRange', $html);
        $this->assertStringContainsString('ui-date-range-edit', $html);
        $this->assertStringContainsString('name="updated_from"', $html);
        $this->assertStringContainsString('name="updated_to"', $html);
        $this->assertStringContainsString('x-teleport="body"', $html);
        $this->assertStringContainsString('id="updated-filter-range"', $html);
    }

    public function test_field_error_renders_accessible_message_optional_icon_and_alpine_attrs(): void
    {
        $plain = Blade::render('<x-ui.field-error id="name-error" message="Enter a dealer name." />');
        $this->assertStringContainsString('id="name-error"', $plain);
        $this->assertStringContainsString('class="ui-field-error"', $plain);
        $this->assertStringContainsString('role="alert"', $plain);
        $this->assertStringContainsString('Enter a dealer name.', $plain);
        $this->assertStringNotContainsString('ui-field-error-with-icon', $plain);

        $withIcon = Blade::render('<x-ui.field-error id="city-error" :icon="true" class="mt-2" x-show="error" x-text="error" x-cloak />');
        $this->assertStringContainsString('id="city-error"', $withIcon);
        $this->assertStringContainsString('ui-field-error ui-field-error-with-icon mt-2', $withIcon);
        $this->assertStringContainsString('ui-field-error-icon', $withIcon);
        $this->assertStringContainsString('x-show="error"', $withIcon);
        $this->assertStringContainsString('x-text="error"', $withIcon);
        $this->assertStringContainsString('x-cloak', $withIcon);
    }

    public function test_validation_banner_renders_title_single_message_and_message_list(): void
    {
        $single = Blade::render('<x-ui.validation-banner title="Blocked" :messages="[\'Complete Business Permit first.\']" />');
        $this->assertStringContainsString('class="ui-validation-banner"', $single);
        $this->assertStringContainsString('role="alert"', $single);
        $this->assertStringContainsString('ui-validation-banner-title', $single);
        $this->assertStringContainsString('Blocked', $single);
        $this->assertStringContainsString('Complete Business Permit first.', $single);
        $this->assertStringNotContainsString('<ul class="ui-validation-banner-list">', $single);

        $multi = Blade::render('<x-ui.validation-banner title="Please fix the following" :messages="[\'Field A is required.\', \'Field B is invalid.\']" />');
        $this->assertStringContainsString('<ul class="ui-validation-banner-list">', $multi);
        $this->assertStringContainsString('<li>Field A is required.</li>', $multi);
        $this->assertStringContainsString('<li>Field B is invalid.</li>', $multi);
    }
}
