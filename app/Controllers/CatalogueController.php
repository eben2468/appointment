<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;
use App\Services\AuditService;

/**
 * The two reference lists an administrator maintains: appointment categories and
 * University departments.
 */
final class CatalogueController extends Controller
{
    // ============================================================ categories

    public function categories(): void
    {
        $rows = Database::all(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM appointments a WHERE a.category_id = c.id) AS appointment_count,
                    (SELECT COUNT(*) FROM appointments a WHERE a.category_id = c.id AND a.appointment_date >= CURDATE()) AS upcoming_count
             FROM appointment_categories c
             ORDER BY c.sort_order, c.name'
        );

        $this->view('admin/categories/index', [
            'title'      => 'Appointment categories',
            'rows'       => $rows,
            'inUse'      => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE category_id IS NOT NULL'),
            'palette'    => $this->palette(),
        ]);
    }

    public function storeCategory(): void
    {
        $data = $this->categoryRules();

        $slug   = Str::slug($data['name']);
        $exists = Database::value('SELECT id FROM appointment_categories WHERE slug = ?', [$slug]);

        if ($exists !== null) {
            $this->back(null, 'A category with a very similar name already exists.', '/admin/categories');

            return;
        }

        $maxOrder = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) FROM appointment_categories');

        $id = Database::insert('appointment_categories', [
            'name'              => $data['name'],
            'slug'              => $slug,
            'description'       => $data['description'] ?? null,
            'colour'            => $data['colour'],
            'default_duration'  => (int) $data['default_duration'],
            'requires_approval' => !empty($data['requires_approval']) ? 1 : 0,
            'is_confidential'   => !empty($data['is_confidential']) ? 1 : 0,
            'is_active'         => 1,
            'sort_order'        => $maxOrder + 10,
            'created_at'        => Dates::utcStamp(),
            'updated_at'        => Dates::utcStamp(),
        ]);

        AuditService::log('create', 'Categories', 'Added the appointment category "' . $data['name'] . '".', 'category', $id);

        $this->redirect('/admin/categories', 'Category added.');
    }

    public function updateCategory(int $id): void
    {
        $category = Database::first('SELECT * FROM appointment_categories WHERE id = ?', [$id]);

        if ($category === null) {
            $this->notFound('That category could not be found.');
        }

        $data = $this->categoryRules();

        Database::update('appointment_categories', [
            'name'              => $data['name'],
            'description'       => $data['description'] ?? null,
            'colour'            => $data['colour'],
            'default_duration'  => (int) $data['default_duration'],
            'requires_approval' => !empty($data['requires_approval']) ? 1 : 0,
            'is_confidential'   => !empty($data['is_confidential']) ? 1 : 0,
            'is_active'         => !empty($data['is_active']) ? 1 : 0,
            'updated_at'        => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        AuditService::log('update', 'Categories', 'Updated the category "' . $data['name'] . '".',
            'category', $id, $category, $data);

        $this->redirect('/admin/categories', 'Category updated.');
    }

    public function deleteCategory(int $id): void
    {
        $category = Database::first('SELECT * FROM appointment_categories WHERE id = ?', [$id]);

        if ($category === null) {
            $this->notFound('That category could not be found.');
        }

        $used = (int) Database::value('SELECT COUNT(*) FROM appointments WHERE category_id = ?', [$id]);

        if ($used > 0) {
            // Deactivate instead: appointments keep their category name in reports.
            Database::update('appointment_categories', [
                'is_active'  => 0,
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            AuditService::log('deactivate', 'Categories',
                sprintf('Deactivated the category "%s" (%d appointment(s) use it).', $category['name'], $used),
                'category', $id);

            $this->redirect('/admin/categories', null,
                'This category is used by ' . $used . ' appointment(s), so it has been switched off rather than '
                . 'deleted. It no longer appears on the request form, and past reports keep their figures.');

            return;
        }

        Database::delete('appointment_categories', 'id = :id', ['id' => $id]);

        AuditService::log('delete', 'Categories', 'Deleted the category "' . $category['name'] . '".',
            'category', $id, $category, null);

        $this->redirect('/admin/categories', 'Category deleted.');
    }

    public function reorderCategories(): void
    {
        $order = $this->request->array('order');
        $rank  = 10;

        foreach ($order as $categoryId) {
            Database::update('appointment_categories', [
                'sort_order' => $rank,
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => (int) $categoryId]);

            $rank += 10;
        }

        AuditService::log('reorder', 'Categories', 'Reordered the appointment categories.', 'category', null);

        if ($this->request->isAjax()) {
            $this->ok('New order saved.');

            return;
        }

        $this->redirect('/admin/categories', 'New order saved.');
    }

    private function categoryRules(): array
    {
        return $this->validate([
            'name'              => 'required|string|min:3|max:120',
            'description'       => 'nullable|string|max:250',
            'colour'            => 'required|regex:/^#[0-9A-Fa-f]{6}$/',
            'default_duration'  => 'required|integer|between:10,480',
            'requires_approval' => 'nullable',
            'is_confidential'   => 'nullable',
            'is_active'         => 'nullable',
        ], [
            'name'             => 'Category name',
            'colour'           => 'Colour',
            'default_duration' => 'Default duration',
        ]);
    }

    /** A small, deliberately restrained set of colours. */
    private function palette(): array
    {
        return [
            '#1557B0' => 'University blue',
            '#274B82' => 'Slate blue',
            '#0E7090' => 'Teal',
            '#0F766E' => 'Green-teal',
            '#067647' => 'Green',
            '#166534' => 'Forest',
            '#C9A227' => 'Gold',
            '#B54708' => 'Amber',
            '#9A3412' => 'Rust',
            '#BE123C' => 'Crimson',
            '#7C3AED' => 'Violet',
            '#334155' => 'Charcoal',
            '#57534E' => 'Stone',
            '#667085' => 'Grey',
        ];
    }

    // =========================================================== departments

    public function departments(): void
    {
        $rows = Database::all(
            'SELECT d.*,
                    (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.deleted_at IS NULL) AS user_count
             FROM departments d ORDER BY d.name'
        );

        $this->view('admin/departments/index', [
            'title' => 'Departments',
            'rows'  => $rows,
        ]);
    }

    public function storeDepartment(): void
    {
        $data = $this->departmentRules();

        $id = Database::insert('departments', [
            'name'       => $data['name'],
            'code'       => $data['code'] ?? null,
            'head_name'  => $data['head_name'] ?? null,
            'email'      => $data['email'] ?? null,
            'phone'      => $data['phone'] ?? null,
            'is_active'  => 1,
            'created_at' => Dates::utcStamp(),
            'updated_at' => Dates::utcStamp(),
        ]);

        AuditService::log('create', 'Departments', 'Added the department "' . $data['name'] . '".', 'department', $id);

        $this->redirect('/admin/departments', 'Department added.');
    }

    public function updateDepartment(int $id): void
    {
        $department = Database::first('SELECT * FROM departments WHERE id = ?', [$id]);

        if ($department === null) {
            $this->notFound('That department could not be found.');
        }

        $data = $this->departmentRules($id);

        Database::update('departments', [
            'name'       => $data['name'],
            'code'       => $data['code'] ?? null,
            'head_name'  => $data['head_name'] ?? null,
            'email'      => $data['email'] ?? null,
            'phone'      => $data['phone'] ?? null,
            'is_active'  => !empty($data['is_active']) ? 1 : 0,
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        AuditService::log('update', 'Departments', 'Updated the department "' . $data['name'] . '".',
            'department', $id, $department, $data);

        $this->redirect('/admin/departments', 'Department updated.');
    }

    public function deleteDepartment(int $id): void
    {
        $department = Database::first('SELECT * FROM departments WHERE id = ?', [$id]);

        if ($department === null) {
            $this->notFound('That department could not be found.');
        }

        $used = (int) Database::value(
            'SELECT COUNT(*) FROM users WHERE department_id = ? AND deleted_at IS NULL',
            [$id]
        );

        if ($used > 0) {
            Database::update('departments', [
                'is_active'  => 0,
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            $this->redirect('/admin/departments', null,
                $used . ' user(s) belong to this department, so it has been switched off rather than deleted. '
                . 'Move them to another department first if you want it removed entirely.');

            return;
        }

        Database::delete('departments', 'id = :id', ['id' => $id]);

        AuditService::log('delete', 'Departments', 'Deleted the department "' . $department['name'] . '".',
            'department', $id, $department, null);

        $this->redirect('/admin/departments', 'Department deleted.');
    }

    private function departmentRules(?int $ignoreId = null): array
    {
        return $this->validate([
            'name'      => 'required|string|min:3|max:150|unique:departments,name' . ($ignoreId !== null ? ',' . $ignoreId : ''),
            'code'      => 'nullable|string|max:30',
            'head_name' => 'nullable|string|max:150',
            'email'     => 'nullable|email|max:190',
            'phone'     => 'nullable|phone|max:40',
            'is_active' => 'nullable',
        ], ['name' => 'Department name']);
    }
}
