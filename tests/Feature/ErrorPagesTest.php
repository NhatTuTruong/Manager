<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_missing_page_uses_the_shared_error_screen(): void
    {
        $this->get('/khong-co-trang-nay')
            ->assertNotFound()
            ->assertSee('Không tìm thấy trang')
            ->assertSee('Đường dẫn không tồn tại hoặc đã được đổi.')
            ->assertSee(config('app.name'))
            ->assertSee('logo/logo.svg', false)
            ->assertSee('favicon.svg', false)
            ->assertSee('Về trang chủ');
    }

    public function test_standard_http_errors_use_the_same_screen(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/_test/forbidden', fn () => abort(403));
            Route::get('/_test/expired', fn () => abort(419));
            Route::get('/_test/busy', fn () => abort(429));
            Route::get('/_test/server', fn () => abort(500));
            Route::get('/_test/maintenance', fn () => abort(503));
        });

        $this->get('/_test/forbidden')
            ->assertForbidden()
            ->assertSee('Không có quyền truy cập');

        $this->get('/_test/expired')
            ->assertStatus(419)
            ->assertSee('Phiên làm việc đã hết hạn');

        $this->get('/_test/busy')
            ->assertStatus(429)
            ->assertSee('Quá nhiều yêu cầu');

        $this->get('/_test/server')
            ->assertStatus(500)
            ->assertSee('Có lỗi xảy ra')
            ->assertDontSee('stack');

        $this->get('/_test/maintenance')
            ->assertStatus(503)
            ->assertSee('Hệ thống đang bảo trì');
    }
}
