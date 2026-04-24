<?php

namespace App\Console\Commands;

use App\Models\Advertisement;
use App\Services\AdvertisementImageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ReorganizeAdvertisementImages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'advertisements:reorganize-images {--dry-run : Run without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'إعادة هيكلة صور الإعلانات: إعادة تسمية، تحويل إلى PNG، ونقل إلى مجلد منفصل';

    /**
     * مسار المجلد الجديد لصور الإعلانات
     */
    private string $newDirectory = 'uploads/advertisements';

    /**
     * قائمة السجلات
     */
    private array $logEntries = [];

    /**
     * عدد الصور المعالجة بنجاح
     */
    private int $successCount = 0;

    /**
     * عدد الصور الفاشلة
     */
    private int $failedCount = 0;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->info('🔍 وضع التجربة - لن يتم إجراء أي تغييرات فعلية');
        }

        $this->info('🚀 بدء عملية إعادة هيكلة صور الإعلانات...');
        $this->newLine();

        // إنشاء المجلد الجديد
        if (! $isDryRun) {
            $this->createNewDirectory();
        }

        // الحصول على جميع الإعلانات التي لديها صور
        $advertisements = Advertisement::whereNotNull('image')
            ->where('image', '!=', '')
            ->get();

        if ($advertisements->isEmpty()) {
            $this->warn('⚠️  لم يتم العثور على إعلانات تحتوي على صور.');

            return Command::SUCCESS;
        }

        $this->info("📦 تم العثور على {$advertisements->count()} إعلان يحتوي على صور.");
        $this->newLine();

        $progressBar = $this->output->createProgressBar($advertisements->count());
        $progressBar->start();

        DB::beginTransaction();
        try {
            $imageService = app(AdvertisementImageService::class);

            foreach ($advertisements as $advertisement) {
                $this->processAdvertisementImage($advertisement, $imageService, $isDryRun);
                $progressBar->advance();
            }

            if (! $isDryRun) {
                DB::commit();
            } else {
                DB::rollBack();
            }

            $progressBar->finish();
            $this->newLine(2);

            // حفظ ملف السجل
            if (! $isDryRun) {
                $this->saveLogFile();
            }

            // عرض الملخص
            $this->displaySummary();

            return Command::SUCCESS;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("❌ حدث خطأ أثناء المعالجة: {$e->getMessage()}");
            Log::error('Error reorganizing advertisement images', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }

    /**
     * إنشاء المجلد الجديد
     */
    private function createNewDirectory(): void
    {
        $publicPath = public_path($this->newDirectory);
        $storagePath = storage_path("app/public/{$this->newDirectory}");

        if (! is_dir($publicPath)) {
            File::makeDirectory($publicPath, 0755, true);
            $this->info("✅ تم إنشاء المجلد: {$this->newDirectory}");
        }

        if (! is_dir($storagePath)) {
            File::makeDirectory($storagePath, 0755, true);
        }
    }

    /**
     * معالجة صورة إعلان واحد
     */
    private function processAdvertisementImage(Advertisement $advertisement, AdvertisementImageService $imageService, bool $isDryRun): void
    {
        try {
            $oldImagePath = $advertisement->image;

            if (empty($oldImagePath)) {
                $this->logEntry($advertisement->id, $oldImagePath, null, $advertisement->user_id, 'فشل', 'مسار الصورة فارغ');
                $this->failedCount++;

                return;
            }

            // الحصول على معرف المستخدم
            $userId = $advertisement->user_id;
            if (! $userId) {
                // إذا لم يكن هناك user_id، استخدم المستخدم الحالي أو admin
                $adminUser = \App\Models\User::where('account_type', 'admin')
                    ->orWhere('account_type', 'assistant')
                    ->orderBy('id')
                    ->first();
                $userId = $adminUser?->id ?? 1;

                // تحديث user_id في قاعدة البيانات
                if (! $isDryRun) {
                    $advertisement->update(['user_id' => $userId]);
                }
            }

            // الحصول على المسار الكامل للصورة القديمة
            $oldFullPath = $this->getFullImagePath($oldImagePath);

            if (! file_exists($oldFullPath)) {
                $this->logEntry($advertisement->id, $oldImagePath, null, $userId, 'فشل', 'الصورة غير موجودة');
                $this->failedCount++;

                return;
            }

            // إنشاء الاسم الجديد
            $newFilename = sprintf('advertisementـid%dـuser_id%d.png', $advertisement->id, $userId);
            $newRelativePath = "{$this->newDirectory}/{$newFilename}";
            $newFullPath = public_path($newRelativePath);

            // تحويل الصورة إلى PNG
            if (! $isDryRun) {
                $this->convertToPng($oldFullPath, $newFullPath);
            }

            // تحديث قاعدة البيانات
            if (! $isDryRun) {
                $advertisement->update(['image' => $newRelativePath]);

                // حذف الصورة القديمة إذا كانت في مجلد مختلف
                if ($oldFullPath !== $newFullPath && file_exists($oldFullPath)) {
                    // لا نحذف الصورة القديمة إذا كانت في نفس المجلد (لتجنب فقدان البيانات)
                    if (dirname($oldFullPath) !== dirname($newFullPath)) {
                        @unlink($oldFullPath);

                        // محاولة حذف من Storage أيضاً
                        $storagePath = str_replace('uploads/', '', $oldImagePath);
                        if (Storage::disk('public')->exists($storagePath)) {
                            Storage::disk('public')->delete($storagePath);
                        }
                    }
                }
            }

            $this->logEntry($advertisement->id, $oldImagePath, $newRelativePath, $userId, 'نجح', 'تمت المعالجة بنجاح');
            $this->successCount++;
        } catch (\Exception $e) {
            $this->logEntry($advertisement->id, $advertisement->image ?? 'غير معروف', null, $advertisement->user_id ?? 0, 'فشل', $e->getMessage());
            $this->failedCount++;
            Log::error('Error processing advertisement image', [
                'advertisement_id' => $advertisement->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * الحصول على المسار الكامل للصورة
     */
    private function getFullImagePath(string $imagePath): string
    {
        // إذا كان المسار يبدأ بـ uploads/ فهو مسار نسبي من public
        if (str_starts_with($imagePath, 'uploads/')) {
            return public_path($imagePath);
        }

        // إذا كان المسار يبدأ بـ advertisements/ فهو في Storage
        if (str_starts_with($imagePath, 'advertisements/')) {
            $storagePath = Storage::disk('public')->path($imagePath);
            if (file_exists($storagePath)) {
                return $storagePath;
            }
        }

        // محاولة كمسار مباشر
        if (file_exists($imagePath)) {
            return $imagePath;
        }

        // محاولة من public
        $publicPath = public_path($imagePath);
        if (file_exists($publicPath)) {
            return $publicPath;
        }

        // محاولة من storage/app/public
        $storagePath = storage_path('app/public/'.$imagePath);
        if (file_exists($storagePath)) {
            return $storagePath;
        }

        return $imagePath;
    }

    /**
     * تحويل الصورة إلى PNG
     */
    private function convertToPng(string $sourcePath, string $destinationPath): void
    {
        $imageInfo = @getimagesize($sourcePath);
        if ($imageInfo === false) {
            throw new \Exception('لا يمكن قراءة معلومات الصورة');
        }

        [$width, $height, $imageType] = $imageInfo;

        // إنشاء صورة من الملف الأصلي
        $sourceImage = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_GIF => @imagecreatefromgif($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            default => throw new \Exception("نوع الصورة غير مدعوم: {$imageType}"),
        };

        if ($sourceImage === false) {
            throw new \Exception('فشل في إنشاء مورد الصورة');
        }

        // إنشاء صورة جديدة
        $newImage = @imagecreatetruecolor($width, $height);
        if ($newImage === false) {
            imagedestroy($sourceImage);
            throw new \Exception('فشل في إنشاء صورة جديدة');
        }

        // الحفاظ على الشفافية للصور PNG و GIF
        if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_GIF) {
            imagealphablending($newImage, false);
            imagesavealpha($newImage, true);
            $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
            imagefill($newImage, 0, 0, $transparent);
        } else {
            // للصور الأخرى، استخدام خلفية بيضاء
            $white = imagecolorallocate($newImage, 255, 255, 255);
            imagefill($newImage, 0, 0, $white);
        }

        // نسخ الصورة
        if (! @imagecopyresampled($newImage, $sourceImage, 0, 0, 0, 0, $width, $height, $width, $height)) {
            imagedestroy($sourceImage);
            imagedestroy($newImage);
            throw new \Exception('فشل في نسخ الصورة');
        }

        // حفظ كـ PNG
        if (! @imagepng($newImage, $destinationPath, 9)) {
            imagedestroy($sourceImage);
            imagedestroy($newImage);
            throw new \Exception('فشل في حفظ الصورة كـ PNG');
        }

        // تنظيف الذاكرة
        imagedestroy($sourceImage);
        imagedestroy($newImage);
    }

    /**
     * إضافة سجل جديد
     */
    private function logEntry(int $advertisementId, ?string $oldPath, ?string $newPath, ?int $userId, string $status, string $notes): void
    {
        $this->logEntries[] = [
            'advertisement_id' => $advertisementId,
            'old_image_path' => $oldPath,
            'new_image_path' => $newPath,
            'user_id' => $userId,
            'status' => $status,
            'notes' => $notes,
            'timestamp' => now()->toDateTimeString(),
        ];
    }

    /**
     * حفظ ملف السجل
     */
    private function saveLogFile(): void
    {
        $logDirectory = storage_path('logs/advertisements-reorganization');
        if (! is_dir($logDirectory)) {
            File::makeDirectory($logDirectory, 0755, true);
        }

        $logFilename = sprintf('reorganization_%s.json', now()->format('Y-m-d_His'));
        $logPath = "{$logDirectory}/{$logFilename}";

        $logData = [
            'reorganization_date' => now()->toDateTimeString(),
            'total_processed' => count($this->logEntries),
            'successful' => $this->successCount,
            'failed' => $this->failedCount,
            'entries' => $this->logEntries,
        ];

        file_put_contents($logPath, json_encode($logData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->info("📝 تم حفظ ملف السجل: {$logPath}");
    }

    /**
     * عرض الملخص
     */
    private function displaySummary(): void
    {
        $this->newLine();
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('📊 ملخص العملية');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info("✅ نجحت: {$this->successCount}");
        $this->info("❌ فشلت: {$this->failedCount}");
        $this->info('📦 المجموع: '.count($this->logEntries));
        $this->info('═══════════════════════════════════════════════════════');
    }
}
