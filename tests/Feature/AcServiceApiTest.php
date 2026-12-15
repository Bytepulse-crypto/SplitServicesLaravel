<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Database\Seeders\AcServiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AcServiceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AcServiceSeeder::class);
    }

    protected function tearDown(): void
    {
        $root = public_path('uploads');
        if (is_dir($root)) {
            foreach (glob($root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    public function test_health_and_unknown_route(): void
    {
        $health = $this->getJson('/api/health');
        $health->assertOk();
        $health->assertJsonPath('success', true);
        $health->assertJsonPath('message', 'API is healthy');
        $health->assertJsonPath('data.status', 'ok');
        $health->assertJsonPath('data.service', 'Split Services');
        $this->assertIsString($health->json('data.timestamp'));
        $this->assertIsFloat($health->json('data.uptime'));

        $this->getJson('/api/does-not-exist')->assertNotFound()->assertExactJson([
            'success' => false,
            'message' => 'Route not found: GET /api/does-not-exist',
        ]);
    }

    public function test_login_normalizes_email_and_rejects_bad_credentials(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'admin@acservice.com',
            'password' => 'wrong',
        ])->assertStatus(401)->assertExactJson([
            'success' => false,
            'message' => 'Invalid email or password',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'missing@acservice.com',
            'password' => 'Admin@123',
        ])->assertStatus(401)->assertJsonPath('message', 'Invalid email or password');

        $this->postJson('/api/auth/login', [])->assertStatus(400)->assertExactJson([
            'success' => false,
            'message' => 'email and password are required',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => ' Admin@ACService.com ',
            'password' => 'Admin@123',
        ]);

        $login->assertOk();
        $login->assertJsonPath('message', 'Login successful');
        $login->assertJsonPath('data.tokenType', 'Bearer');
        $login->assertJsonPath('data.expiresIn', '7d');
        $login->assertJsonPath('data.user.email', 'admin@acservice.com');
        $login->assertJsonPath('data.user.role', 'ADMIN');
        $login->assertJsonPath('data.user.isActive', true);
        $this->assertIsBool($login->json('data.user.isActive'));
        $this->assertSame(
            ['id', 'role', 'name', 'phone', 'email', 'isActive', 'createdAt'],
            array_keys($login->json('data.user'))
        );

        $payload = $this->jwtPayload($login->json('data.token'));
        $this->assertSame((int) $login->json('data.user.id'), (int) $payload['sub']);
        $this->assertSame('ADMIN', $payload['role']);
        $this->assertSame('admin@acservice.com', $payload['email']);
        $this->assertEqualsWithDelta(10080 * 60, $payload['exp'] - $payload['iat'], 5);

        $this->getJson('/api/dashboard')->assertStatus(401)->assertJsonPath('message', 'Authentication required');
        $this->getJson('/api/dashboard', ['Authorization' => 'Bearer not-a-jwt'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Invalid or expired token');
        $this->getJson('/api/dashboard', ['Authorization' => 'Token abc'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Authentication required');

        $me = $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$login->json('data.token'),
        ]);
        $me->assertOk();
        $me->assertJsonPath('message', 'Current user');
        $this->assertArrayHasKey('updatedAt', $me->json('data.user'));
    }

    public function test_technician_crud_permissions_and_boolean_status(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $tech = $this->token('ali.tech@acservice.com', 'Tech@123');

        $this->getJson('/api/technicians', $this->bearer($tech))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Insufficient permissions');

        $created = $this->postJson('/api/technicians', [
            'name' => 'Sara Tech',
            'email' => ' sara@acservice.com ',
            'password' => 'Tech@123',
            'phone' => '03009998877',
        ], $this->bearer($admin));

        $created->assertCreated();
        $created->assertJsonPath('message', 'Technician created');
        $created->assertJsonPath('data.email', 'sara@acservice.com');
        $created->assertJsonPath('data.openJobsCount', 0);
        $created->assertJsonPath('data.openJobs', []);
        $this->assertArrayNotHasKey('role', $created->json('data'));
        $this->assertArrayNotHasKey('password', $created->json('data'));

        $this->postJson('/api/technicians', [
            'name' => 'Dup',
            'email' => 'Sara@acservice.com',
            'password' => 'Tech@123',
        ], $this->bearer($admin))->assertStatus(409)->assertJsonPath('message', 'Email already in use');

        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();

        $this->patchJson('/api/technicians/'.$ali->id.'/status', [
            'isActive' => 'false',
        ], $this->bearer($admin))->assertStatus(400)->assertJsonPath('message', 'isActive boolean is required');

        $this->patchJson('/api/technicians/'.$ali->id.'/status', [
            'isActive' => 1,
        ], $this->bearer($admin))->assertStatus(400)->assertJsonPath('message', 'isActive boolean is required');

        $deactivated = $this->patchJson('/api/technicians/'.$ali->id.'/status', [
            'isActive' => false,
        ], $this->bearer($admin));
        $deactivated->assertOk();
        $deactivated->assertJsonPath('message', 'Technician deactivated');
        $deactivated->assertJsonPath('data.isActive', false);
        $this->assertIsBool($deactivated->json('data.isActive'));

        $this->postJson('/api/auth/login', [
            'email' => 'ali.tech@acservice.com',
            'password' => 'Tech@123',
        ])->assertStatus(403)->assertJsonPath('message', 'Account is deactivated. Contact admin.');

        $this->getJson('/api/auth/me', $this->bearer($tech))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Account is deactivated');

        $this->getJson('/api/technicians/1', $this->bearer($admin))
            ->assertNotFound()
            ->assertJsonPath('message', 'Technician not found');

        $this->patchJson('/api/technicians/'.$ali->id.'/status', [
            'isActive' => true,
        ], $this->bearer($admin))->assertOk()->assertJsonPath('message', 'Technician activated');

        $updated = $this->putJson('/api/technicians/'.$ali->id, [
            'phone' => '',
            'password' => '',
            'name' => ' Ali Updated ',
        ], $this->bearer($admin));
        $updated->assertOk();
        $updated->assertJsonPath('message', 'Technician updated');
        $updated->assertJsonPath('data.name', 'Ali Updated');
        $updated->assertJsonPath('data.phone', '');

        $this->postJson('/api/auth/login', [
            'email' => 'ali.tech@acservice.com',
            'password' => 'Tech@123',
        ])->assertOk();
    }

    public function test_complaint_lifecycle_scoping_and_notifications(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $tech = $this->token('ali.tech@acservice.com', 'Tech@123');
        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();
        $year = now()->utc()->year;

        $created = $this->postJson('/api/complaints', [
            'customerName' => ' Ahmed Khan ',
            'customerPhone' => '03001112233',
            'customerAddress' => 'House 12, Lahore',
            'description' => 'AC not cooling',
            'notes' => '',
            'receivedAt' => '2026-10-13T09:30:00.000Z',
        ], $this->bearer($admin));

        $created->assertCreated();
        $created->assertJsonPath('message', 'Complaint created');
        $created->assertJsonPath('data.status', 'NEW');
        $created->assertJsonPath('data.technician', null);
        $created->assertJsonPath('data.notes', null);
        $created->assertJsonPath('data.jobNumber', sprintf('JOB-%d-00001', $year));
        $created->assertJsonPath('data.receivedAt', '2026-10-13T09:30:00.000Z');
        $created->assertJsonPath('data.history.0.note', 'Complaint created');
        $created->assertJsonPath('data.history.0.oldStatus', null);
        $created->assertJsonPath('data.history.0.newStatus', 'NEW');
        $this->assertArrayNotHasKey('password', $created->json('data'));
        $this->assertSame(
            ['id', 'name', 'role'],
            array_keys($created->json('data.history.0.changedBy'))
        );

        $id = $created->json('data.id');

        $this->getJson('/api/complaints/'.$id, $this->bearer($tech))
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only access jobs assigned to you');

        $this->getJson('/api/complaints?dateFrom=2026-10-13&dateTo=2026-10-13', $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->getJson('/api/complaints?dateFrom=2026-10-14', $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonPath('data.pagination.totalPages', 1);

        $assigned = $this->patchJson('/api/complaints/'.$id.'/assign', [
            'technicianId' => $ali->id,
        ], $this->bearer($admin));
        $assigned->assertOk();
        $assigned->assertJsonPath('message', 'Technician assigned');
        $assigned->assertJsonPath('data.status', 'ASSIGNED');
        $assigned->assertJsonPath('data.technician.name', 'Ali Technician');
        $assigned->assertJsonPath('data.history.1.note', 'Assigned to Ali Technician');
        $this->assertNotNull($assigned->json('data.assignedAt'));

        $notes = $this->getJson('/api/notifications', $this->bearer($tech));
        $notes->assertOk();
        $notes->assertJsonPath('message', 'Notifications fetched');
        $notes->assertJsonPath('data.items.0.title', 'Job assigned');
        $notes->assertJsonPath('data.items.0.type', 'JOB_ASSIGNED');
        $notes->assertJsonPath('data.items.0.isRead', false);
        $notes->assertJsonPath('data.unreadCount', 1);
        $this->assertIsBool($notes->json('data.items.0.isRead'));

        $list = $this->getJson('/api/complaints', $this->bearer($tech));
        $list->assertOk();
        $list->assertJsonPath('message', 'Complaints fetched');
        $list->assertJsonPath('data.pagination.total', 1);
        $this->assertArrayNotHasKey('photos', $list->json('data.items.0'));
        $this->assertArrayNotHasKey('history', $list->json('data.items.0'));
        $this->assertSame(
            ['id', 'name', 'phone', 'email'],
            array_keys($list->json('data.items.0.technician'))
        );

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'DONE',
            'completionNote' => 'nope',
        ], $this->bearer($tech))->assertStatus(400)->assertJsonPath(
            'message',
            'Technician cannot change status from ASSIGNED to DONE'
        );

        $progress = $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'in_progress',
            'note' => 'Reached site',
        ], $this->bearer($tech));
        $progress->assertOk();
        $progress->assertJsonPath('message', 'Status updated');
        $progress->assertJsonPath('data.status', 'IN_PROGRESS');
        $progress->assertJsonPath('data.history.2.note', 'Reached site');
        $this->assertNotNull($progress->json('data.startedAt'));

        $adminNotes = $this->getJson('/api/notifications', $this->bearer($admin));
        $adminNotes->assertJsonPath('data.items.0.title', 'Job in progress');
        $adminNotes->assertJsonPath('data.items.0.type', 'JOB_IN_PROGRESS');

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'DONE',
        ], $this->bearer($tech))->assertStatus(400)->assertJsonPath(
            'message',
            'completionNote is required when marking job as DONE'
        );

        $done = $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'DONE',
            'completionNote' => 'Replaced capacitor.',
        ], $this->bearer($tech));
        $done->assertOk();
        $done->assertJsonPath('data.completionNote', 'Replaced capacitor.');
        $this->assertNotNull($done->json('data.completedAt'));

        $this->getJson('/api/notifications', $this->bearer($admin))
            ->assertJsonPath('data.items.0.title', 'Job completed')
            ->assertJsonPath('data.items.0.type', 'JOB_DONE');

        $this->patchJson('/api/complaints/'.$id.'/assign', [
            'technicianId' => $ali->id,
        ], $this->bearer($admin))->assertStatus(400)->assertJsonPath('message', 'Cannot reassign a completed job');

        $secondTech = $this->postJson('/api/technicians', [
            'name' => 'Other Tech',
            'email' => 'other@acservice.com',
            'password' => 'Tech@123',
        ], $this->bearer($admin));
        $secondTech->assertCreated();
        $otherToken = $this->token('other@acservice.com', 'Tech@123');

        $this->getJson('/api/complaints/'.$id, $this->bearer($otherToken))
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only access jobs assigned to you');

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'IN_PROGRESS',
        ], $this->bearer($otherToken))->assertStatus(403)->assertJsonPath(
            'message',
            'You can only update jobs assigned to you'
        );
    }

    public function test_assign_keeps_in_progress_and_create_with_technician_notifies(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();

        $created = $this->postJson('/api/complaints', [
            'customerName' => 'Sara',
            'customerPhone' => '0300',
            'customerAddress' => 'Street',
            'description' => 'Leak',
            'technicianId' => $ali->id,
        ], $this->bearer($admin));
        $created->assertCreated();
        $created->assertJsonPath('data.status', 'ASSIGNED');
        $created->assertJsonPath('data.history.0.newStatus', 'ASSIGNED');
        $created->assertJsonPath('data.history.0.note', 'Complaint created');
        $assignedAt = $created->json('data.assignedAt');
        $id = $created->json('data.id');

        $tech = $this->token('ali.tech@acservice.com', 'Tech@123');
        $this->getJson('/api/notifications', $this->bearer($tech))
            ->assertJsonPath('data.items.0.title', 'New job assigned');

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'IN_PROGRESS',
        ], $this->bearer($tech))->assertOk();

        $reassigned = $this->patchJson('/api/complaints/'.$id.'/assign', [
            'technicianId' => $ali->id,
        ], $this->bearer($admin));
        $reassigned->assertOk();
        $reassigned->assertJsonPath('data.status', 'IN_PROGRESS');
        $reassigned->assertJsonPath('data.assignedAt', $assignedAt);

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'IN_PROGRESS',
        ], $this->bearer($admin))->assertStatus(400)->assertJsonPath('message', 'Status is already set to this value');

        $updated = $this->putJson('/api/complaints/'.$id, [
            'notes' => '',
            'description' => '',
        ], $this->bearer($admin));
        $updated->assertOk();
        $updated->assertJsonPath('message', 'Complaint updated');
        $updated->assertJsonPath('data.notes', '');
        $updated->assertJsonPath('data.description', '');
        $updated->assertJsonPath('data.status', 'IN_PROGRESS');
        $this->assertCount(3, $updated->json('data.history'));
    }

    public function test_photos_notifications_and_dashboard(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $tech = $this->token('ali.tech@acservice.com', 'Tech@123');
        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();

        $complaint = $this->postJson('/api/complaints', [
            'customerName' => 'Ahmed Khan',
            'customerPhone' => '03001112233',
            'customerAddress' => 'House 12, Lahore',
            'description' => 'AC not cooling',
            'technicianId' => $ali->id,
        ], $this->bearer($admin));
        $id = $complaint->json('data.id');

        $this->post('/api/complaints/'.$id.'/photos', [
            'photos' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ], $this->bearer($tech))->assertStatus(400)->assertJsonPath(
            'message',
            'Only JPEG, PNG, and WebP images are allowed'
        );

        $this->post('/api/complaints/'.$id.'/photos', [], $this->bearer($tech))
            ->assertStatus(400)
            ->assertJsonPath('message', 'At least one photo is required');

        $files = [];
        for ($i = 0; $i < 11; $i++) {
            $files[] = UploadedFile::fake()->image('p'.$i.'.jpg', 8, 8);
        }
        $this->post('/api/complaints/'.$id.'/photos', ['photos' => $files], $this->bearer($tech))
            ->assertStatus(400)
            ->assertJsonPath('message', 'Too many files');

        $upload = $this->post('/api/complaints/'.$id.'/photos', [
            'photos' => UploadedFile::fake()->image('before.jpg', 1800, 40),
        ], $this->bearer($tech));
        $upload->assertCreated();
        $upload->assertJsonPath('message', 'Photos uploaded');
        $url = $upload->json('data.photos.0.url');
        $this->assertIsString($url);
        $this->assertMatchesRegularExpression('#^/uploads/'.$id.'/.*\.jpg$#', $url);
        $this->assertSame('image/jpeg', $upload->json('data.photos.0.mimeType'));
        $this->assertSame('before.jpg', $upload->json('data.photos.0.originalName'));
        $this->assertSame('Ali Technician', $upload->json('data.photos.0.technicianName'));
        $this->assertSame('Ali Technician', $upload->json('data.photos.0.uploadedBy.name'));
        $this->assertSame('TECHNICIAN', $upload->json('data.photos.0.uploadedBy.role'));
        $this->assertSame((int) $ali->id, $upload->json('data.photos.0.uploadedBy.id'));
        $path = public_path(ltrim($url, '/'));
        $this->assertFileExists($path);
        $this->assertSame("\xFF\xD8", file_get_contents($path, false, null, 0, 2));

        $detail = $this->getJson('/api/complaints/'.$id, $this->bearer($admin));
        $detail->assertJsonPath('data.history.1.note', 'Uploaded 1 photo(s)');
        $detail->assertJsonPath('data.history.1.oldStatus', 'ASSIGNED');
        $detail->assertJsonPath('data.history.1.newStatus', 'ASSIGNED');

        $photoId = $upload->json('data.photos.0.id');
        $this->deleteJson('/api/complaints/'.$id.'/photos/'.$photoId, [], $this->bearer($tech))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Insufficient permissions');

        $this->deleteJson('/api/complaints/'.$id.'/photos/'.$photoId, [], $this->bearer($admin))
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Photo deleted',
                'data' => null,
            ]);
        $this->assertFileDoesNotExist($path);

        $readAll = $this->patchJson('/api/notifications/read-all', [], $this->bearer($tech));
        $readAll->assertOk();
        $readAll->assertJsonPath('message', 'All notifications marked as read');
        $this->assertIsInt($readAll->json('data.updated'));
        $this->assertGreaterThan(0, $readAll->json('data.updated'));

        $this->patchJson('/api/notifications/read-all', [], $this->bearer($tech))
            ->assertOk()
            ->assertJsonPath('data.updated', 0);

        $this->getJson('/api/notifications?unreadOnly=true', $this->bearer($tech))
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonPath('data.unreadCount', 0)
            ->assertJsonPath('data.pagination.totalPages', 1);

        $dashboard = $this->getJson('/api/dashboard', $this->bearer($admin));
        $dashboard->assertOk();
        $dashboard->assertJsonPath('message', 'Dashboard data');
        $this->assertSame(
            ['new', 'assigned', 'inProgress', 'done', 'total'],
            array_keys($dashboard->json('data.counts'))
        );
        foreach ($dashboard->json('data.counts') as $count) {
            $this->assertIsInt($count);
        }
        $this->assertArrayNotHasKey('photos', $dashboard->json('data.recentComplaints.0'));
        $this->assertSame(
            ['id', 'name', 'phone', 'email'],
            array_keys($dashboard->json('data.jobsByTechnician.0.technician'))
        );
        $this->assertSame('Ali Technician', $dashboard->json('data.jobsByTechnician.0.technician.name'));
        $this->assertSame(0, $dashboard->json('data.jobsByTechnician.0.unitsInstalled'));

        $this->getJson('/api/technicians', $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.items.0.openJobsCount', 1);
        $this->assertArrayNotHasKey('openJobs', $this->getJson('/api/technicians', $this->bearer($admin))->json('data.items.0'));

        $detailTech = $this->getJson('/api/technicians/'.$ali->id, $this->bearer($admin));
        $detailTech->assertJsonPath('data.openJobsCount', 1);
        $detailTech->assertJsonPath('data.openJobs.0.id', $id);
    }

    public function test_inactive_technician_cannot_be_assigned_and_is_hidden_from_dashboard(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();

        $this->patchJson('/api/technicians/'.$ali->id.'/status', [
            'isActive' => false,
        ], $this->bearer($admin))->assertOk();

        $this->postJson('/api/complaints', [
            'customerName' => 'Ahmed',
            'customerPhone' => '0300',
            'customerAddress' => 'House',
            'description' => 'No cool',
            'technicianId' => $ali->id,
        ], $this->bearer($admin))->assertStatus(400)->assertJsonPath('message', 'Cannot assign inactive technician');

        $dashboard = $this->getJson('/api/dashboard', $this->bearer($admin));
        $dashboard->assertOk();
        $this->assertSame([], $dashboard->json('data.jobsByTechnician'));
        $this->assertSame(0, $dashboard->json('data.counts.total'));
    }

    public function test_search_summary_history_and_website_requests(): void
    {
        $admin = $this->token('admin@acservice.com', 'Admin@123');
        $tech = $this->token('ali.tech@acservice.com', 'Tech@123');
        $ali = User::query()->where('email', 'ali.tech@acservice.com')->firstOrFail();
        $year = now()->utc()->year;

        $created = $this->postJson('/api/complaints', [
            'customerName' => 'Shujat Sahib',
            'customerPhone' => '923125575711',
            'customerAddress' => 'Bahria Town 7&8 (RWP), Rawalpindi',
            'description' => 'Free Split AC Installation',
            'units' => 2,
            'technicianId' => $ali->id,
        ], $this->bearer($admin));
        $created->assertCreated();
        $created->assertJsonPath('data.units', 2);
        $created->assertJsonPath('data.complaintNo', sprintf('JOB-%d-00001', $year));
        $created->assertJsonPath('data.summary.description', 'Free Split AC Installation');
        $created->assertJsonPath('data.summary.remarks', null);
        $created->assertJsonPath('data.summary.closedOn', null);
        $id = $created->json('data.id');
        $complaintNo = $created->json('data.complaintNo');

        $this->getJson('/api/complaints?complaintNo='.$complaintNo, $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.complaintNo', $complaintNo);

        $this->getJson('/api/complaints?complaintNo=00001&status=DONE', $this->bearer($tech))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);

        $lookup = $this->getJson('/api/complaints/lookup?complaintNo=00001', $this->bearer($tech));
        $lookup->assertOk();
        $lookup->assertJsonPath('data.id', $id);
        $lookup->assertJsonPath('data.customerName', 'Shujat Sahib');

        $this->getJson('/api/complaints/lookup', $this->bearer($admin))
            ->assertStatus(400)
            ->assertJsonPath('message', 'complaintNo is required');

        $summary = $this->patchJson('/api/complaints/'.$id.'/summary', [
            'remarks' => 'Outdoor unit fitted on the back wall.',
            'description' => 'Split AC installation, 1.5 ton',
        ], $this->bearer($tech));
        $summary->assertOk();
        $summary->assertJsonPath('message', 'Summary updated');
        $summary->assertJsonPath('data.summary.remarks', 'Outdoor unit fitted on the back wall.');
        $summary->assertJsonPath('data.summary.description', 'Split AC installation, 1.5 ton');
        $summary->assertJsonPath('data.notes', 'Outdoor unit fitted on the back wall.');
        $summary->assertJsonPath('data.description', 'Split AC installation, 1.5 ton');
        $summary->assertJsonPath('data.history.1.note', 'Summary updated');

        $other = $this->postJson('/api/technicians', [
            'name' => 'Other Tech',
            'email' => 'other.history@acservice.com',
            'password' => 'Tech@123',
        ], $this->bearer($admin));
        $other->assertCreated();
        $otherToken = $this->token('other.history@acservice.com', 'Tech@123');

        $this->patchJson('/api/complaints/'.$id.'/summary', [
            'remarks' => 'Should not save',
        ], $this->bearer($otherToken))->assertStatus(403);

        $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'IN_PROGRESS',
        ], $this->bearer($tech))->assertOk();

        $done = $this->patchJson('/api/complaints/'.$id.'/status', [
            'status' => 'DONE',
            'completionNote' => 'Installation completed.',
        ], $this->bearer($tech));
        $done->assertOk();
        $done->assertJsonPath('data.summary.completionNote', 'Installation completed.');
        $this->assertNotNull($done->json('data.summary.closedOn'));

        $closed = $this->getJson('/api/complaints/lookup?complaintNo='.$complaintNo, $this->bearer($admin));
        $closed->assertOk();
        $closed->assertJsonPath('data.status', 'DONE');
        $this->assertNotNull($closed->json('data.summary.closedOn'));

        $home = $this->getJson('/api/home', $this->bearer($tech));
        $home->assertOk();
        $home->assertJsonPath('data.appName', 'Split Services');
        $home->assertJsonPath('data.counts.assigned', 0);
        $home->assertJsonPath('data.counts.inProgress', 0);
        $home->assertJsonPath('data.counts.completed', 1);
        $home->assertJsonPath('data.counts.unitsInstalled', 2);

        $history = $this->getJson('/api/history', $this->bearer($tech));
        $history->assertOk();
        $history->assertJsonPath('data.unitsInstalled', 2);
        $history->assertJsonPath('data.items.0.complaintNo', $complaintNo);
        $history->assertJsonPath('data.pagination.total', 1);

        $adminHistory = $this->getJson('/api/history', $this->bearer($admin));
        $adminHistory->assertOk();
        $adminHistory->assertJsonPath('data.appName', 'Split Services');
        $adminHistory->assertJsonPath('data.unitsInstalled', 2);
        $names = collect($adminHistory->json('data.technicians'))->pluck('name')->all();
        $this->assertContains('Ali Technician', $names);
        $aliRow = collect($adminHistory->json('data.technicians'))->firstWhere('id', $ali->id);
        $this->assertSame(2, $aliRow['unitsInstalled']);

        $oneTech = $this->getJson('/api/history?technicianId='.$ali->id, $this->bearer($admin));
        $oneTech->assertOk();
        $oneTech->assertJsonPath('data.technician.name', 'Ali Technician');
        $oneTech->assertJsonPath('data.items.0.id', $id);

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $form = $this->post('/service-requests', [
            'name' => 'Website Customer',
            'phone' => '03001234567',
            'service' => 'AC Installation',
            'area' => 'Rawalpindi',
            'message' => 'Need a split AC installed tomorrow.',
        ]);
        $form->assertRedirect();
        $requestNumber = $form->getSession()->get('request_number');
        $this->assertSame(sprintf('JOB-%d-00002', $year), $requestNumber);

        $listed = $this->getJson('/api/service-requests?requestNumber='.$requestNumber, $this->bearer($tech));
        $listed->assertOk();
        $listed->assertJsonPath('message', 'Website requests fetched');
        $listed->assertJsonPath('data.pagination.total', 1);
        $listed->assertJsonPath('data.items.0.requestNumber', $requestNumber);
        $listed->assertJsonPath('data.items.0.name', 'Website Customer');
        $listed->assertJsonPath('data.items.0.service', 'AC Installation');
        $listed->assertJsonPath('data.items.0.status', 'new');
        $requestId = $listed->json('data.items.0.id');

        $this->getJson('/api/service-requests/lookup?requestNumber='.$requestNumber, $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.id', $requestId)
            ->assertJsonPath('data.message', 'Need a split AC installed tomorrow.');

        $this->patchJson('/api/service-requests/'.$requestId.'/status', [
            'status' => 'contacted',
        ], $this->bearer($tech))->assertStatus(403);

        $this->patchJson('/api/service-requests/'.$requestId.'/status', [
            'status' => 'contacted',
        ], $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.status', 'contacted')
            ->assertJsonPath('data.complaintNo', $requestNumber);

        $opened = $this->getJson('/api/complaints/lookup?complaintNo='.$requestNumber, $this->bearer($admin));
        $opened->assertOk();
        $opened->assertJsonPath('data.source', 'website');
        $opened->assertJsonPath('data.status', 'NEW');
        $opened->assertJsonPath('data.customerName', 'Website Customer');
        $opened->assertJsonPath('data.customerAddress', 'Rawalpindi');
        $opened->assertJsonPath('data.complaintNo', $requestNumber);
        $websiteComplaintId = $opened->json('data.id');
        $this->assertSame($websiteComplaintId, $listed->json('data.items.0.complaintId'));

        $this->getJson('/api/complaints?complaintNo='.$requestNumber, $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $websiteComplaintId)
            ->assertJsonPath('data.items.0.source', 'website');

        $this->patchJson('/api/complaints/'.$websiteComplaintId.'/status', [
            'status' => 'DONE',
            'completionNote' => 'Installed from the website request.',
        ], $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.status', 'DONE')
            ->assertJsonPath('data.complaintNo', $requestNumber);

        $this->getJson('/api/service-requests/'.$requestId, $this->bearer($admin))
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.complaintId', $websiteComplaintId)
            ->assertJsonPath('data.complaintNo', $requestNumber);
    }

    private function token(string $email, string $password): string
    {
        return $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => $password,
        ])->assertOk()->json('data.token');
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function jwtPayload(string $token): array
    {
        $segment = explode('.', $token)[1] ?? '';
        $segment .= str_repeat('=', (4 - strlen($segment) % 4) % 4);
        $decoded = json_decode(base64_decode(strtr($segment, '-_', '+/')), true);

        return is_array($decoded) ? $decoded : [];
    }
}
