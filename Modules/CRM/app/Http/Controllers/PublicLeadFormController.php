<?php

namespace Modules\CRM\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\CRM\Models\LeadCustomField;
use Modules\CRM\Models\LeadForm;
use Modules\CRM\Services\LeadFormService;

class PublicLeadFormController extends Controller
{
    public function __construct(
        private readonly LeadFormService $forms,
    ) {}

    public function show(string $token): View
    {
        $form = $this->forms->findPublishedByToken($token);
        abort_unless($form instanceof LeadForm, 404);

        $customFields = LeadCustomField::query()
            ->where('project_id', $form->project_id)
            ->get()
            ->keyBy('id');

        return view('crm::leads.forms.public', [
            'form'         => $form,
            'customFields' => $customFields,
            'submitted'    => (bool) session('crm_form_submitted'),
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $form = $this->forms->findPublishedByToken($token);
        abort_unless($form instanceof LeadForm, 404);

        $data = $request->validate($this->forms->submissionRules($form));

        // Lead intake decides where it goes; a repeat enquiry is logged on the existing lead.
        // The visitor sees the same thank-you either way.
        $this->forms->submit($form, $data, 'web_form');

        return redirect()->route('crm.public-forms.show', $token)->with('crm_form_submitted', true);
    }
}
