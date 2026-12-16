<?php

namespace App\Http\Controllers;

use App\Models\Template;
use App\Services\EmailRenderer;
use Database\Seeders\StarterTemplates;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index()
    {
        $templates = Template::orderBy('name')->get();

        return view('templates.index', compact('templates'));
    }

    public function create()
    {
        return view('templates.create', ['starters' => StarterTemplates::all()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starter' => ['nullable', 'string', 'max:50'],
        ]);

        $design = StarterTemplates::all()[$data['starter'] ?? '']['design'] ?? EmailRenderer::defaultDesign();

        $template = Template::create([
            'name' => $data['name'],
            'design' => $design,
            'html' => EmailRenderer::render($design),
        ]);

        return redirect()->route('builder.edit', ['template', $template->id]);
    }

    public function update(Request $request, Template $template)
    {
        $template->update($request->validate(['name' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'Template renamed.');
    }

    public function destroy(Template $template)
    {
        $template->delete();

        return redirect()->route('templates.index')->with('status', 'Template deleted.');
    }

    public function duplicate(Template $template)
    {
        $copy = $template->replicate();
        $copy->name = $template->name.' (copy)';
        $copy->save();

        return redirect()->route('templates.index')->with('status', 'Template duplicated.');
    }
}
