<?php
/**
 * REDCap External Module: Schedule Link Tags
 * @author Luke Stevens, Murdoch Children's Research Institute
 */
namespace MCRI\ScheduleLinkTags;

use ExternalModules\AbstractExternalModule;

class ScheduleLinkTags extends AbstractExternalModule
{
    private int $project_id;
    private ?string $record;
    private int $arm_id;
    private int $arm_num;
    private int $event_id;
    private string $instrument;
    private int $instance;
    private array $record_schedule;
    private array $record_schedule_updated;
    private array $tagged_fields;
    private array $tagged_fields_in_context;
    private array $dd;
    protected static $AllTags = array('@EVENT-DATE','@EVENT-TIME','@EVENT-STATUS','@EVENT-NOTES');
    
    /**
     * redcap_data_entry_form_top()
     * 1. Render icons to indicate where form fields are linked to event properties
     * 2. Pick up event data and use as default values for new forms
     */
    public function redcap_data_entry_form_top($project_id, $record, $instrument, $event_id, $group_id, $repeat_instance): void {
        if (!$this->initialise($project_id, $record, $instrument, $event_id, $repeat_instance, true)) return;

        $this->tagged_fields_in_context = $this->getTaggedFieldsFiltered(false, true);
        if (empty($this->tagged_fields_in_context)) return;

        $this->setDefaultFieldValues();

        $this->initializeJavascriptModuleObject();
        
        ?>
        <style type="text/css">
            /* EM Schedule Link Tags: CSS */
            .slt-icon { color: #22224c; }
        </style>
        <script type="text/javascript">
            /* EM Schedule Link Tags: JS */
            $(function(){
                var module = <?=$this->getJavascriptModuleObjectName()?>;
                module.tagged_fields = JSON.parse('<?= \json_encode_rc($this->tagged_fields_in_context) ?>')
                module.iconSpan = '<span class="slt-icon fs14 mx-1" data-bs-toggle="tooltip" data-bs-trigger="hover focus" data-bs-placement="right"><i class="far fa-calendar-alt"></i></span>'

                module.findInput = function(field) {
                    return $('[name='+field+']:first');
                };

                module.findGroupInputs = function(field) {
                    let input = $('[name='+field+']:first');
                    let type = module.getFieldType(field)
                    if (type=='radio') {
                        return $('[name='+field+'___radio]'); // group of input type="radio", one per value
                    } else {
                        return $(input);
                    }
                };

                module.getFieldType = function(field) {
                    let f = module.findInput(field); type = '';
                    let elemTag = $(f).eq(0).prop('nodeName');
                    let elemType = $(f).eq(0).prop('type')
                    if (elemTag=='INPUT' && $(f).eq(0).hasClass('hiddenradio')) {
                        type = 'radio';
                    } else if (elemTag=='INPUT' && $(f).eq(0).hasClass('hasDatepicker')) {
                        type = 'text-datetime';
                    } else if (elemTag=='INPUT' && $(f).eq(0).hasClass('autosug-ont-field')) {
                        type = 'text-ontology';
                    } else if (elemTag=='INPUT' && elemType=='text') {
                        type = 'text';
                    } else if (elemTag=='SELECT' && $(f).eq(0).hasClass('rc-autocomplete')) {
                        type = 'dropdown-autocomplete';
                    } else if (elemTag=='SELECT') {
                        type = 'dropdown';
                    } else if (elemTag=='TEXTAREA') {
                        type = 'notes';
                    }
                    return type;
                };

                module.appendIcons = function(field) {
                    let elContent = '';
                    const type = module.getFieldType(field.field_name);
                    const span = $(module.iconSpan);
                    switch (field.tag) {
                        case '@EVENT-DATE': elContent = 'Event Date'; break;
                        case '@EVENT-STATUS': elContent = 'Event Date'; break;
                        case '@EVENT-NOTES': elContent = 'Event Notes'; break;
                        case '@EVENT-TIME': 
                            if (field.field_val_type == 'time') {
                                elContent = 'Event Time'; 
                            } else {
                                elContent = 'Event Date/Time'; 
                            }
                            break;
                        default: break;
                    }
                    if (field.is_valid) {
                        elContent = elContent+': '+field.target_event_label;
                    } else {
                        elContent = elContent+': Action tag "'+field.tag+'" is not valid for this field type.';
                        $(span).addClass('text-danger');
                    }
                    $(span).attr('data-bs-title', elContent);
                    if (type=='dropdown-autocomplete') {
                        module.findInput(field.field_name).closest('span[data-kind=field-value]').find('div').append(span);
                    } else if (type=='radio') {
                        let radioButtons = module.findGroupInputs(field.field_name);
                        if ($(radioButtons).eq(0).parent('td.choicematrix').length) {
                            $(radioButtons).eq(0).closest('table[role=presentation]').siblings('.resetLinkParent:first').prepend(span);
                        } else {
                            $(radioButtons).eq(0).closest('span[data-kind=field-value]').siblings('.resetLinkParent:first').prepend(span);
                        }
                    } else if (type=='notes') {
                        module.findInput(field.field_name).closest('span[data-kind=field-value]').append(span);
                    } else if (type=='text-datetime') {
                        module.findInput(field.field_name).closest('span').parent().find('span.df').append(span);
                    } else {
                        module.findInput(field.field_name).after(span);
                    }
                }

                module.initialise = function() {
                    console.log(module.tagged_fields);
                    module.tagged_fields.forEach(tagged_field => {
                        module.appendIcons(tagged_field);
                    });
                    const triggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
                    const tooltipList = [...triggerList].map(triggerEl => new bootstrap.Tooltip(triggerEl));
                    //const popoverList = [...triggerList].map(triggerEl => new bootstrap.Popover(triggerEl));
                };
                module.initialise();
            });
        </script>
        <?php
    }

    /**
     * redcap_survey_form_top()
     * 1. Pick up event data and use as default values for new surveys
     */
    public function redcap_survey_page_top($project_id, $record, $instrument, $event_id, $group_id, $survey_hash, $response_id, $repeat_instance) {
        if (!$this->initialise($project_id, $record, $instrument, $event_id, $repeat_instance, false)) return;

        $this->tagged_fields_in_context = $this->getTaggedFieldsFiltered(true, true);
        if (empty($this->tagged_fields_in_context)) return;

        $this->setDefaultFieldValues();
    }

    /**
     * redcap_save_record()
     * Update schedule events with data from saved form fields
     */
    public function redcap_save_record(int $project_id, string $record, string $instrument, int $event_id, ?int $group_id=null, ?string $survey_hash=null, ?int $response_id=null, ?int $repeat_instance=1): void {
        if (!$this->initialise($project_id, $record, $instrument, $event_id, $repeat_instance, false)) return;

        $this->tagged_fields_in_context = $this->getTaggedFieldsFiltered(true, true);
        if (empty($this->tagged_fields_in_context)) return;

        $this->record_schedule_updated = $this->record_schedule;

        // find field data in $_POST and update record_schedule 
        // - if form submitted with empty date then repopulate form field with event date 
        // - if form submitted with status value not 0-4 then set event to 0, "Due date"
        foreach ($this->tagged_fields_in_context as $tagged_field) {
            $tag = $tagged_field['tag'];
            $target_event = $tagged_field['target_event_id'];
            $field = $tagged_field['field_name'];
            $valType = $tagged_field['field_val_type'];

            if (!isset($_POST[$field])) continue;
            $postVal = $_POST[$field];

            // cal_id, event_id, event_date, event_time, event_status, notes
            switch ($tag) {
                case '@EVENT-DATE':
                    if (empty($postVal)) {
                        // event date cannot be empty - set current date to POST so it gets saved
                        $_POST[$field] = $this->record_schedule[$target_event]['event_date'];
                    } else if ($postVal !== $this->record_schedule[$target_event]['event_date']) {
                        $this->record_schedule_updated[$target_event]['event_date'] = $postVal;
                    }
                    break;
                
                case '@EVENT-TIME':
                    // event time can be empty
                    if ($valType === 'time') {
                        if ($postVal !== $this->record_schedule[$target_event]['event_time']) {
                            $this->record_schedule_updated[$target_event]['event_time'] = $postVal;
                        }
                    } else { // datetime
                        if (empty($postVal)) {
                            // event datetime cannot be empty - set current date (midnight) to POST so it gets saved
                            $_POST[$field] = $this->record_schedule[$target_event]['event_date'].' 00:00:00';
                            $this->record_schedule_updated[$target_event]['event_time'] = '00:00';
                        } else {
                            list($dt,$tm) = explode(' ', $postVal);

                            if ($dt !== $this->record_schedule[$target_event]['event_date'] ||
                                $tm !== $this->record_schedule[$target_event]['event_time']) 
                            {
                                $this->record_schedule_updated[$target_event]['event_date'] = $dt;
                                $this->record_schedule_updated[$target_event]['event_time'] = $tm;
                            }
                        }
                    }
                    break;
                
                case '@EVENT-STATUS':
                    $postVal = intval($postVal);
                    if ($postVal < 0 || $postVal > 4) $postVal = 0;
                    if ($postVal !== $this->record_schedule[$target_event]['event_status']) {
                        $this->record_schedule_updated[$target_event]['event_status'] = $postVal;
                    }
                    break;
                
                case '@EVENT-NOTES':
                    $postVal = trim($postVal);
                    if ($postVal !== $this->record_schedule[$target_event]['notes']) {
                        $this->record_schedule_updated[$target_event]['notes'] = $postVal;
                    }
                    break;

                default:
                    break;
            }
        }
        $this->propagateScheduleChange(true);
    }

    /**
     * initialise()
     */
    protected function initialise(int $project_id, ?string $record, string $instrument, int $event_id, ?int $repeat_instance=1, $includeInvalidTags=false): bool {
        $this->project_id = $project_id;
        if (empty($this->project_id)) return false;

        $this->record = $record;
        $this->event_id = $event_id;
        $this->instrument = $instrument;
        $this->instance = $repeat_instance;

        global $Proj;
        if (!isset($Proj)) return false;
        if (!$this->schedulingEnabled()) return false;

        $this->arm_id = $Proj->eventInfo[$this->event_id]['arm_id'];
        $this->arm_num = $Proj->eventInfo[$this->event_id]['arm_num'];

        if (!$this->isRecordScheduled()) return false;

        $this->setRecordSchedule();

        $this->dd = json_decode(\REDCap::getDataDictionary($this->project_id, 'json', true, null, null, false));
        $this->tagged_fields = $this->tagged_fields_in_context = array();
        $this->setTaggedFields(!$includeInvalidTags);
        return true;
    }

    /**
     * redcap_every_page_before_render()
     * Detect schedule changes and propagate to tagged fields (where event data already exists)
     * Catch:
     * 1. Generate schedule 
     * 2. Edit event from View Schedule Page
     * 3. Edit event from Calendar popup
     */
    public function redcap_every_page_before_render($project_id): void {
        if (!defined('USERID')) return;
        if (!defined('PAGE')) return;
        if (PAGE!=='Calendar/calendar_popup_ajax.php' && PAGE!=='Calendar/scheduling_ajax.php') return;
        if (empty($project_id)) return;
        $this->project_id = $project_id;

        $action = $_POST['action'] ?? $_GET['action'] ?? null;
        if (is_null($action)) return;
        if (!in_array($action, array('adddates','edit_single','edit_date','edit_time','edit_status','edit_notes'))) return;

        global $user_rights;
        if ($user_rights['calendar'] != 1) return;

        if ($action === 'adddates') {
            $this->processGenerateScheduleRequest();
        } else {
            $this->processSingleEventRequest();
        }
    }

    /**
     * setDefaultFieldValues()
     * If tagged fields do not yet hae saved data then pick up calendar event data and use as default values (using @SETVALUE in case form not completely fresh)
     * @return void
     */
    protected function setDefaultFieldValues(): void {
        global $Proj;
        // pick up data from schedule to use as default values in new events
        foreach ($this->tagged_fields_in_context as $tagged_field) {
            $fname = $tagged_field['field_name'];
            $evtId = $tagged_field['target_event_id'];
            $value = '';
            switch ($tagged_field['tag']) {
                case '@EVENT-DATE': $key = 'event_date'; break;
                case '@EVENT-STATUS': $key = 'event_status'; break;
                case '@EVENT-NOTES': $key = 'notes'; break;
                case '@EVENT-TIME': 
                    $key = 'event_time';
                    if (starts_with($Proj->metadata[$fname]['element_validation_type'],'datetime')) {
                        $value = $this->record_schedule[$evtId]['event_date'].' ';
                    }
                    break;
                default: $key = null;
            }
            if (is_null($key)) continue;
            $value .= $this->record_schedule[$evtId][$key];

            // check the field does not have a different value, e.g. from an import, and use @SETVALUE to get the value form the calendar into the field
            $currentValue = $this->readSingleFieldValue($this->project_id, $this->record, $this->event_id, $tagged_field['field_name'], $this->instance);
            if (is_null($currentValue) || $currentValue=='') {
                $Proj->metadata[$fname]['misc'] = str_replace('@SETVALUE=', '@.OFF.SETVALUE=', str_replace('@DEFAULT=', '@.OFF.DEFAULT=', $Proj->metadata[$fname]['misc']));
                $Proj->metadata[$fname]['misc'] .= " @SETVALUE='$value'";
            }
        }        
    }

    /**
     * schedulingEnabled()
     * Is the Scheduling module enabled for the current project?
     * @return bool
     */
    protected function schedulingEnabled(): bool {
        global $Proj;
        return $Proj->project['scheduling']=='1';
    }

    /**
     * isRecordScheduled()
     * Does the current record have a schedule created for the arm of the current event?
     * (Nb. check for all arm events in case the schedule entry for the current event has been deleted.)
     * @return bool
     */
    protected function isRecordScheduled(): bool {
        $sql = 'select count(*) as events_in_schedule
                from redcap_events_calendar 
                where project_id=? 
                and record=?
                and event_id in (
                    select event_id
                    from redcap_events_arms ea
                    inner join redcap_events_metadata em on ea.arm_id=em.arm_id
                    where ea.project_id=?
                    and ea.arm_id=?
                )';
        $calendar_count = db_result($this->query($sql, [$this->project_id, $this->record, $this->project_id, $this->arm_id]), 0);
        return $calendar_count > 0;
    }

    /**
     * setRecordSchedule()
     * Read the schedule for the current record and arm, and populate the object's `record_schedule` array property.
     * @return void
     */
    protected function setRecordSchedule(): void {
        $this->record_schedule = array();
        $sql = 'select cal_id, event_id, event_date, event_time, event_status, notes
                from redcap_events_calendar 
                where project_id=? 
                and record=?
                and event_id in (
                    select event_id
                    from redcap_events_arms ea
                    inner join redcap_events_metadata em on ea.arm_id=em.arm_id
                    where ea.project_id=?
                    and ea.arm_id=?
                )';
        $result = $this->query($sql, [$this->project_id, $this->record, $this->project_id, $this->arm_id]);
        while ($row = $result->fetch_assoc()) {
            $this->record_schedule[$row['event_id']] = $row;
        }
    }

    /**
     * processGenerateScheduleRequest()
     * Handle the generation of new schedule for existing record
     */
    protected function processGenerateScheduleRequest(): void {
        global $Proj, $user_rights;

        $this->record = $_GET['idnumber'];
        $this->arm_num = $_GET['arm'];
        $this->arm_id = $Proj->getArmIdFromArmNum($this->arm_num);
        $this->instrument = '';
        $this->instance = 1;

        // check that record exists for arm and user's dag (if applicable)
        if (!\Records::recordExists($this->project_id, $this->record, $this->arm_num)) return;
        if (!empty($user_rights['group_id'])) {
            $redcap_data = method_exists('\REDCap', 'getDataTable') ? \REDCap::getDataTable($this->pid) : "redcap_data";
            $q = $this->query(
                "select 1 from $redcap_data where project_id = ? and record = ? and field_name = '__GROUPID__' and value = ?",
                [$this->project_id, $this->record, $user_rights['group_id']]
            );
            if ($q->num_rows === 0) return; // record in user's dag not found
        }
        
        $event_ids = $this->escape(explode(',', $_POST['event_ids']));
        $dates = $this->escape(explode(',', $_POST['dates']));
        $times = $this->escape(explode(',', $_POST['times']));

        if (!(count($event_ids) === count($dates) && count($event_ids) === count($times))) return; // expect same number of each (times elements may be empty values)

        $this->dd = json_decode(\REDCap::getDataDictionary($this->project_id, 'json', true, null, null, false));
        $this->setTaggedFields(true);
        if (empty($this->tagged_fields)) return;

        // record schedule not yet wrriten so create an empty place...
        $this->record_schedule = array();
        $this->record_schedule_updated = array();
        for ($i=0; $i < count($event_ids); $i++) { 
            $cal_prop = array(
                'cal_id' => null, 
                'event_id' => $event_ids[$i], 
                'event_date' => null, 
                'event_time' => '', 
                'event_status' => '0', 
                'notes' => ''
            );
            $this->record_schedule[$event_ids[$i]] = $cal_prop;

            $cal_prop['event_date'] = trim($dates[$i]);
            $cal_prop['event_time'] = trim($times[$i]);
            $this->record_schedule_updated[$event_ids[$i]] = $cal_prop;
        }

        $this->propagateScheduleChange(false);
    }

    /**
     * processSingleEventRequest()
     * Handle the edit of a single calendar event
     */
    protected function processSingleEventRequest(): void {
        global $Proj;

        $cal_id = $_POST['cal_id'] ?? $_GET['cal_id'] ?? null;
        if (is_null($cal_id)) return;

        $cal_prop = $this->getEventsCalendarRowById($cal_id, $this->project_id);
        if (is_null($cal_prop)) return;

        $this->record = $cal_prop['record'];
        $this->event_id = $cal_prop['event_id'];
        $this->arm_id = $Proj->eventInfo[$this->event_id]['arm_id'];
        $this->arm_num = $Proj->eventInfo[$this->event_id]['arm_num'];

        // check that record for cal_id exists and matches any submitted record id
        if (!\Records::recordExists($this->project_id, $this->record, $this->arm_num)) return;
        if (isset($_POST['idnumber']) && $_POST['idnumber'] !== $this->record) return;

        // check user dag does not restrict access to the record for this cal entry
        if (!empty($user_rights['group_id']) && $user_rights['group_id'] != $cal_prop['group_id']) return;

        // read schedule properties for provided cal entry (i.e. record and event)
        if (!$this->initialise($this->project_id, $this->record, /*$instrument*/'', $this->event_id, 1)) return;
        if (empty($this->tagged_fields)) return;

        $requestEventDate = $_POST['event_date'] ?? $_GET['event_date'] ?? '';
        $requestEventDate = \DateTimeRC::format_user_datetime($requestEventDate, \DateTimeRC::get_user_format_full(), 'Y-M-D_24');
        $requestEventTime = $_POST['event_time'] ?? $_GET['event_time'] ?? '';
        $requestEventStatus = $_POST['event_status'] ?? $_GET['event_status'] ?? '';
        $requestNotes = $_POST['notes'] ?? $_GET['notes'] ?? '';

        $this->record_schedule_updated = $this->record_schedule;

        $this->record_schedule_updated[$this->event_id]['event_date'] = trim($requestEventDate);
        $this->record_schedule_updated[$this->event_id]['event_time'] = trim($requestEventTime);
        $this->record_schedule_updated[$this->event_id]['event_status'] = intval($requestEventStatus);
        $this->record_schedule_updated[$this->event_id]['notes'] = trim($requestNotes);

        $other_rows = $_GET['other_rows'] ?? '';
        $daydiff = $_GET['daydiff'] ?? '';

        if (!empty($other_rows) && !empty($daydiff) && abs(intval($daydiff)) > 0) {
            // adjusting dates for subsequent events too
            foreach (explode(',', $other_rows) as $other_row_id) {
                if (empty($other_row_id)) continue;
                $cal_row = $this->getEventsCalendarRowById($other_row_id, $this->project_id);
                $other_event = $cal_row['event_id'];
                
                $current = $this->record_schedule[$other_event]['event_date'];
                $adjusted = $this->adjustDateByDays($current, $daydiff);
                $this->record_schedule_updated[$other_event]['event_date'] = $adjusted->format('Y-m-d');
            }
        }
        $this->propagateScheduleChange(false);
    }

    /**
     * getTaggedFieldsFiltered()
     * Set array containing the subset of fields that meet the filter requirements.
     * @param bool valid only
     * @param bool current event/instrument context only
     * @return array
     */
    protected function getTaggedFieldsFiltered(bool $validOnly=false, bool $currentContextOnly=false): array {
        $filteredTaggedFields = array();

        foreach ($this->tagged_fields as $tagged_field) {
            $is_valid = $tagged_field['is_valid'];
            $field_form_name = $tagged_field['form_name'];
            $field_event_id = $tagged_field['field_event_id'];
            $in_context = ($field_form_name == $this->instrument && $field_event_id == $this->event_id);

            if (
                (!$validOnly || ($validOnly && $is_valid)) &&
                (!$currentContextOnly || ($currentContextOnly && $in_context)) 
            ) {
                $filteredTaggedFields[] = $tagged_field;
            }
        }
        return $filteredTaggedFields;
    }

    /**
     * setTaggedFields()
     * Set array of fields 
     * @return void
     */
    protected function setTaggedFields(): void {
        global $Proj;
        if (is_array($this->tagged_fields) && !empty($this->tagged_fields)) return; // already done
        $this->tagged_fields = array();

        foreach ($Proj->eventsForms as $this_event => $eventForms) {
            if ($Proj->isRepeatingEvent($this_event)) continue;

            foreach ($eventForms as $form) {
                if ($Proj->isRepeatingForm($this_event, $form)) continue;

                $instrumentDD = array_filter($this->dd, fn($obj) => $obj->form_name == $form);
            
                foreach ($instrumentDD as $field) {
                    $evaluatedFieldAnnotation = \Form::replaceIfActionTag($field->field_annotation, $this->project_id, $this->record ?? '1', $this_event, $field->form_name, $this->instance);
            
                    foreach (static::$AllTags as $tag) {
            
                        if (strpos($evaluatedFieldAnnotation, $tag)!==false) {
                            $event_ref = \Form::getValueInActionTag($evaluatedFieldAnnotation, $tag);
                            $target_event_id = (empty($event_ref)) ? $this_event : \REDCap::getEventIdFromUniqueEvent($event_ref);
                            $is_valid = $this->validateFieldForTag($field, $tag);
            
                            $this->tagged_fields[] = array(
                                'tag' => $tag,
                                'field_name' => $field->field_name,
                                'form_name' => $field->form_name,
                                'field_val_type' => $field->text_validation_type_or_show_slider_number,
                                'field_event_id' => $this_event,       // event tagged field is designated to
                                'field_event_label' => \REDCap::getEventNames(false, false, $target_event_id),
                                'target_event_id' => $target_event_id, // event tag relates to (default is same as designated event)
                                'target_event_label' => \REDCap::getEventNames(false, false, $target_event_id),
                                'is_valid' => $is_valid
                            );
                        }
                    }
                }
            }
        }

        $this->tagged_fields = $this->escape($this->tagged_fields);
    }

    /**
     * validateFieldForTag()
     * Is the field configured appropriately for the tag it has been given? E.g. @EVENT-DATE should only be applied to date fields (ymd/dmy/mdy).
     * @param object $field
     * @param string $tag
     * @return bool
     */
    protected function validateFieldForTag(object $field, string $tag): bool {
        switch ($tag) {
            case '@EVENT-DATE': 
                return $field->field_type==='text' && 
                        starts_with($field->text_validation_type_or_show_slider_number, 'date') &&
                        !starts_with($field->text_validation_type_or_show_slider_number, 'datetime'); 
                break;
            case '@EVENT-TIME': 
                return $field->field_type==='text' && 
                        (starts_with($field->text_validation_type_or_show_slider_number, 'datetime') || $field->text_validation_type_or_show_slider_number==='time'); 
                break;
            case '@EVENT-STATUS': 
                return $field->field_type==='dropdown' || $field->field_type==='radio'; 
                break;
            case '@EVENT-NOTES': 
                return $field->field_type==='notes'; 
                break;
            default: return false;
        }
    }

    /** 
     * getSqlForLogging()
     * Get SQL with ? placeholders replaced by parameter values for the purposes of logging 
     * e.g. "select a from b where c=?" / ['d'] -> "select a from b where c='d'"
     * @param string sql
     * @param array params
     * @return array sql with params inserted
     */
    protected function getSqlForLogging(string $sql, array $params) : string {
        return implode('', array_map('implode', array_map(null, explode('?',$sql), array_map(fn($p):mixed=>(is_numeric($p))?$p:"'".str_replace("'","\'",$p)."'",$params))));
    }

    protected function getStatusValueLabel(int $value): string {
        $statusEnum = array(
            0 => \RCView::tt('scheduling_71', false), // Due Date
            1 => \RCView::tt('scheduling_72', false), // Scheduled
            2 => \RCView::tt('scheduling_73', false), // Confirmed
            3 => \RCView::tt('scheduling_74', false), // Cancelled
            4 => \RCView::tt('scheduling_75', false)  // No Show
        );
        return $statusEnum[$value];
    }
    
    /**
     * propagateScheduleChange()
     * Compare record schedule with updated record schedule and if changes detected then:
     * - Save updated record data intagged fields to calendar and other tagged fields
     * - Save updated calendar event details to tagged fields
     * @param bool update calendar (no need to update here if source of change is a calendar edit)
     */
    protected function propagateScheduleChange(bool $updateCalendar): void {

        if (empty($this->record_schedule) || empty($this->record_schedule_updated)) return;
        if (empty($this->tagged_fields)) $this->setTaggedFields(true);

        if (array_keys($this->record_schedule) !== array_keys($this->record_schedule_updated)) {
            $this->log('Unexpected discrepancy between current and updated record schedule');
            return;
        }

        // find which events have any data - won't propagate to tagged fields in events where no data yet exists
        $recordEventData = \REDCap::getData(array(
            'return_format' => 'array', 
            'records' => $this->record,
            'fields' => $this->getRecordIdField()
        ));
        if (empty($recordEventData)) return;

        $saveData = array();

        foreach (array_keys($this->record_schedule) as $updated_event_id) {
            $current = $this->record_schedule[$updated_event_id];
            $updated = $this->record_schedule_updated[$updated_event_id];

            if ($current === $updated) continue; // no changes to this event - move to next

            if ($updateCalendar) $this->updateCalendarEvent($updated_event_id);

            foreach ($this->tagged_fields as $tagged_field) {
                
                if (!isset($recordEventData[$this->record][$tagged_field['field_event_id']])) continue; // do not write to fields in events where there is not yet any data saved
                
                if ($updated_event_id != $tagged_field['target_event_id']) continue; // tagged field is not for the current event's data

                $updated_event_date = $updated['event_date'];
                $updated_event_time = $updated['event_time'];
                $updated_event_datetime = $updated_event_date.' '.((empty($updated_event_time)) ? '00:00:00' : $updated_event_time);
                $updated_event_status = $updated['event_status'];
                $updated_event_notes = $updated['notes'];

                switch ($tagged_field['tag']) {
                    case '@EVENT-DATE':
                        $saveData[$this->record][$tagged_field['field_event_id']][$tagged_field['field_name']] = $updated_event_date;
                        break;
                    
                    case '@EVENT-TIME':
                        if (starts_with($tagged_field['field_val_type'], 'datetime')) {
                            $saveData[$this->record][$tagged_field['field_event_id']][$tagged_field['field_name']] = $updated_event_datetime;
                        } else {
                            $saveData[$this->record][$tagged_field['field_event_id']][$tagged_field['field_name']] = $updated_event_time;
                        }
                        break;
                    
                    case '@EVENT-STATUS':
                        $saveData[$this->record][$tagged_field['field_event_id']][$tagged_field['field_name']] = $updated_event_status;
                        break;
                    
                    case '@EVENT-NOTES':
                        $saveData[$this->record][$tagged_field['field_event_id']][$tagged_field['field_name']] = $updated_event_notes;
                        break;
                    
                    default:
                        break;
                }
            }
        }
        
        if (empty($saveData)) return; // no edit to event with saved data

        try {
            $saveResult = \REDCap::saveData('array', $saveData, 'overwrite');

            if (isset($saveResult['errors']) && !empty($saveResult['errors'])) {
                $detail = "Errors: ".print_r($saveResult['errors'], true);
                throw new \Exception($detail);
            }
        } catch(\Throwable $th) {
            $title = "Schedule Link Tags external module";
            $detail = "Record update failed: ".$th->getMessage();
            \REDCap::logEvent($title, $detail, '', $this->record);
        }
    }

    /**
     * updateCalendarEvent()
     * Save updated data for the specified event id to the record's schedule in the calendar, and log the update
     * @param int eventid
     * @return void
     */
    protected function updateCalendarEvent(int $updatedEventId): void {
        $eventData = $this->record_schedule_updated[$updatedEventId];
        $sql = "UPDATE redcap_events_calendar SET event_date = ?, event_time = ?, event_status = ?, notes = ? WHERE cal_id = ? LIMIT 1";
        $params = [$eventData['event_date'], $eventData['event_time'], $eventData['event_status'], $eventData['notes'], $eventData['cal_id']];
        $this->query($sql, $params);
        
        $sql_log = $this->getSqlForLogging($sql, $params);
        $eventLbl = \REDCap::getEventNames(false, false, $updatedEventId);
        $data_values = "Record: {$this->record}, Event: $eventLbl, Date: {$eventData['event_date']}, Time: {$eventData['event_time']}, Status: ".$this->getStatusValueLabel($eventData['event_status']);
        \Logging::logEvent($sql_log, 'redcap_events_calendar', 'MANAGE', $this->record, $data_values, 'Edit calendar event (EM Schedule Link Tags)');
    }

    /**
     * getEventsCalendarRowById()
     * Read a single row from redcap_events_calendar 
     * @param int cal_id
     * @param int project_id
     * @return array or null if not found
     */
    protected function getEventsCalendarRowById($cal_id, $project_id) {
        $q = $this->query(
            'select cal_id,record,project_id,event_id,group_id,event_date,event_time,event_status,notes from redcap_events_calendar where cal_id = ? and project_id = ? limit 1',
            [$cal_id, $project_id]
        );
        if($q->num_rows === 0) return null;
        return $q->fetch_assoc(); // row 1 of 1
    }

    /**
     * adjustDateByDays()
     * @param mixed $date_value DateTime or string castable date/datetime
     * @param mixed $days number of days e.g. as int or string
     * @return DateTime
     */
    protected function adjustDateByDays(mixed $date_value, mixed $days): \DateTime {
        $adjust = intval($days);
        if ($date_value instanceof \DateTime) {
            $date = $date_value;
        } else {
            $date = new \DateTime((string)$date_value);
        }
        if ($adjust > 0) {
            return $date->modify("+$adjust days");
        } else if ($adjust < 0) {
            return $date->modify("-".abs($adjust)." days");
        }
        return $date;
    }

    /**
     * readSingleFieldValue()
     * Read the current value for the specified project/record/event/field/instance
     */
    protected function readSingleFieldValue($project_id, $record, $event_id, $field_name, $instance) {
        $redcap_data = method_exists('\REDCap', 'getDataTable') ? \REDCap::getDataTable($project_id) : "redcap_data";
        $q = $this->query(
            "select value from $redcap_data where project_id = ? and record = ? and event_id = ? and field_name = ? and coalesce(instance,1) = ? limit 1",
            [intval($project_id), $this->escape((string)$record), intval($event_id), $this->escape((string)$field_name), intval($instance)]
        );
        if ($q->num_rows === 0) return null;
        return $q->fetch_assoc()['value'];
    }
}