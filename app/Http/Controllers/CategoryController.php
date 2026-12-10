<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;

class CategoryController extends Controller
{
    /**
     * Display a listing of categories.
     */
    public function list(): View
    {
        Gate::authorize('viewAny', Category::class);

        $categories = Category::withCount('assets')->orderBy('name')->get();

        return view('categories.list', compact('categories'));
    }

    /**
     * Show the form for creating a new category.
     */
    public function showCreateForm(): View
    {
        Gate::authorize('create', Category::class);

        return view('categories.create-form');
    }

    /**
     * Store a newly created category in storage.
     */
    public function create(ServerRequestInterface $request): RedirectResponse
    {
        $input = $request->getParsedBody() ?? [];
        Gate::authorize('create', Category::class);

        $validated = Validator::make($input, [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:categories,code',
            'description' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'กรุณากรอกชื่อหมวดหมู่',
            'code.required' => 'กรุณากรอกรหัสย่อหมวดหมู่',
            'code.unique' => 'รหัสย่อหมวดหมู่นี้มีอยู่ในระบบแล้ว',
        ])->validate();

        try {
            Category::create($validated);

            return redirect()->to(session('bookmarks.categories', route('categories.index')))
                ->with('success', "เพิ่มหมวดหมู่ '{$validated['name']}' เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    /**
     * Show the form for editing the specified category.
     */
    public function showUpdateForm(Category $category): View
    {
        Gate::authorize('update', $category);

        return view('categories.update-form', compact('category'));
    }

    /**
     * Update the specified category in storage.
     */
    public function update(ServerRequestInterface $request, Category $category): RedirectResponse
    {
        $input = $request->getParsedBody() ?? [];
        Gate::authorize('update', $category);

        $validated = Validator::make($input, [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:categories,code,'.$category->id,
            'description' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'กรุณากรอกชื่อหมวดหมู่',
            'code.required' => 'กรุณากรอกรหัสย่อหมวดหมู่',
            'code.unique' => 'รหัสย่อหมวดหมู่นี้มีอยู่ในระบบแล้ว',
        ])->validate();

        try {
            $category->update($validated);

            return redirect()->to(session('bookmarks.categories', route('categories.index')))
                ->with('success', "อัปเดตข้อมูลหมวดหมู่ '{$category->name}' เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    /**
     * Remove the specified category from storage.
     */
    public function delete(Category $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        // ป้องกันการลบหากยังมีครุภัณฑ์สังกัดหมวดหมู่นี้อยู่
        if ($category->assets()->count() > 0) {
            return redirect()->to(session('bookmarks.categories', route('categories.index')))
                ->with('error', "ไม่สามารถลบหมวดหมู่ '{$category->name}' ได้ เนื่องจากยังมีครุภัณฑ์สังกัดอยู่ {$category->assets()->count()} รายการ");
        }

        try {
            $categoryName = $category->name;
            $category->delete();

            return redirect()->to(session('bookmarks.categories', route('categories.index')))
                ->with('success', "ลบหมวดหมู่ '{$categoryName}' เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }
}
