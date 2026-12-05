<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Auth\EditProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EditProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('public');
    }

    public function test_guest_is_redirected_from_profile(): void
    {
        $this->get(EditProfile::getUrl())->assertRedirect('/login');
    }

    public function test_profile_page_shows_avatar_tab_for_any_account(): void
    {
        $employee = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => ['stores'],
        ]);
        $this->actingAs($employee);

        $this->get(EditProfile::getUrl())
            ->assertOk()
            ->assertSee('Hồ sơ', false)
            ->assertSee('Ảnh đại diện', false);

        Livewire::test(EditProfile::class)
            ->assertFormFieldExists('name')
            ->assertFormFieldExists('avatar_path');
    }

    public function test_manager_cannot_change_personal_information(): void
    {
        $employee = User::factory()->create([
            'role' => UserRole::Manager,
            'name' => 'Nhan Vien',
            'email' => 'nhanvien@affmanager.test',
            'permissions' => ['stores'],
        ]);
        $this->actingAs($employee);

        $this->get(EditProfile::getUrl())
            ->assertOk()
            ->assertSee('Ảnh đại diện vẫn có thể cập nhật', false)
            ->assertSee('Lưu thay đổi', false);

        Livewire::test(EditProfile::class)
            ->assertFormFieldDisabled('name')
            ->assertFormFieldDisabled('email')
            ->assertFormFieldDisabled('password')
            ->assertFormFieldEnabled('avatar_path')
            ->set('data.name', 'Ten moi')
            ->set('data.email', 'hacked@affmanager.test')
            ->set('data.password', 'new-password-1')
            ->set('data.passwordConfirmation', 'new-password-1')
            ->set('data.currentPassword', 'password')
            ->call('save')
            ->assertHasNoFormErrors();

        $employee->refresh();
        $this->assertSame('Nhan Vien', $employee->name);
        $this->assertSame('nhanvien@affmanager.test', $employee->email);
        $this->assertTrue(Hash::check('password', $employee->password));

        Livewire::test(EditProfile::class)
            ->fillForm([
                'avatar_path' => UploadedFile::fake()->image('avatar.png', 80, 80),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $employee->refresh();
        $this->assertSame('Nhan Vien', $employee->name);
        $this->assertSame('nhanvien@affmanager.test', $employee->email);
        $this->assertNotEmpty($employee->avatar_path);
        Storage::disk('public')->assertExists($employee->avatar_path);
    }

    public function test_viewer_can_still_update_their_name(): void
    {
        $viewer = User::factory()->create([
            'role' => UserRole::Viewer,
            'name' => 'Nguoi Xem',
        ]);
        $this->actingAs($viewer);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Nguoi Xem Moi',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Nguoi Xem Moi', $viewer->refresh()->name);
    }

    public function test_user_can_upload_and_replace_their_avatar(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'avatar_path' => UploadedFile::fake()->image('avatar.png', 120, 120),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertNotEmpty($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);
        $this->assertSame('/storage/'.$user->avatar_path, $user->getFilamentAvatarUrl());
        $this->assertSame(url('/storage/'.$user->avatar_path), Filament::getUserAvatarUrl($user));

        $previous = $user->avatar_path;

        Livewire::test(EditProfile::class)
            ->fillForm([
                'avatar_path' => UploadedFile::fake()->image('next.jpg', 80, 80),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertNotSame($previous, $user->avatar_path);
        Storage::disk('public')->assertMissing($previous);
        Storage::disk('public')->assertExists($user->avatar_path);
    }

    public function test_avatar_change_does_not_affect_another_account(): void
    {
        $first = User::factory()->create(['role' => UserRole::Viewer]);
        $second = User::factory()->create(['role' => UserRole::Viewer]);
        $this->actingAs($first);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'avatar_path' => UploadedFile::fake()->image('mine.png', 64, 64),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotEmpty($first->refresh()->avatar_path);
        $this->assertNull($second->refresh()->avatar_path);
        $this->assertNull($second->getFilamentAvatarUrl());
    }
}
