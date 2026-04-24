<?php

namespace App\Console\Commands;

use App\Models\ProductType;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ReorganizeProductTypeImages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'product-types:reorganize-images {--dry-run : Run without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'إعادة هيكلة صور أنواع المنتجات: إعادة تسمية، تحويل إلى PNG، ونقل إلى مجلد منفصل';

    /**
     * مسار المجلد الجديد لصور أنواع المنتجات
     */
    private string $newDirectory = 'uploads/product-types';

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

        $this->info('🚀 بدء عملية إعادة هيكلة صور أنواع المنتجات...');
        $this->newLine();

        // الحصول على أول مستخدم إداري
        $adminUser = $this->getAdminUser();
        if (! $adminUser) {
            $this->error('❌ لم يتم العثور على مستخدم إداري. سيتم استخدام user_id = 1 كافتراضي.');
            $adminUserId = 1;
        } else {
            $adminUserId = $adminUser->id;
            $this->info("✅ تم العثور على المستخدم الإداري: {$adminUser->name} (ID: {$adminUserId})");
        }

        $this->newLine();

        // إنشاء المجلد الجديد
        if (! $isDryRun) {
            $this->createNewDirectory();
        }

        // الحصول على جميع أنواع المنتجات التي لديها صور
        $productTypes = ProductType::whereNotNull('image')
            ->where('image', '!=', '')
            ->get();

        if ($productTypes->isEmpty()) {
            $this->warn('⚠️  لم يتم العثور على أنواع منتجات تحتوي على صور.');

            return Command::SUCCESS;
        }

        $this->info("📦 تم العثور على {$productTypes->count()} نوع منتج يحتوي على صور.");
        $this->newLine();

        $progressBar = $this->output->createProgressBar($productTypes->count());
        $progressBar->start();

        DB::beginTransaction();
        try {
            foreach ($productTypes as $productType) {
                $this->processProductTypeImage($productType, $adminUserId, $isDryRun);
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
            Log::error('Error reorganizing product type images', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }

    /**
     * الحصول على أول مستخدم إداري
     */
    private function getAdminUser(): ?User
    {
        return User::where('account_type', 'admin')
            ->orWhere('account_type', 'assistant')
            ->orderBy('id')
            ->first();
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
     * معالجة صورة نوع منتج واحد
     */
    private function processProductTypeImage(ProductType $productType, int $userId, bool $isDryRun): void
    {
        try {
            $oldImagePath = $productType->image;

            if (empty($oldImagePath)) {
                $this->logEntry($productType->id, $oldImagePath, null, $userId, 'فشل', 'مسار الصورة فارغ');
                $this->failedCount++;

                return;
            }

            // الحصول على المسار الكامل للصورة القديمة
            $oldFullPath = $this->getFullImagePath($oldImagePath);

            if (! file_exists($oldFullPath)) {
                $this->logEntry($productType->id, $oldImagePath, null, $userId, 'فشل', 'الصورة غير موجودة');
                $this->failedCount++;

                return;
            }

            // إنشاء الاسم الجديد
            $newFilename = sprintf('Producttypeid%d_userid%d.png', $productType->id, $userId);
            $newRelativePath = "{$this->newDirectory}/{$newFilename}";
            $newFullPath = public_path($newRelativePath);

            // تحويل الصورة إلى PNG
            if (! $isDryRun) {
                $this->convertToPng($oldFullPath, $newFullPath);
            }

            // تحديث قاعدة البيانات
            if (! $isDryRun) {
                $productType->update(['image' => $newRelativePath]);

                // حذف الصورة القديمة إذا كانت في مجلد مختلف
                if ($oldFullPath !== $newFullPath && file_exists($oldFullPath)) {
                    // لا نحذف الصورة القديمة إذا كانت في نفس المجلد (لتجنب فقدان البيانات)
                    if (dirname($oldFullPath) !== dirname($newFullPath)) {
                        @unlink($oldFullPath);
                    }
                }
            }

            $this->logEntry($productType->id, $oldImagePath, $newRelativePath, $userId, 'نجح', 'تمت المعالجة بنجاح');
            $this->successCount++;
        } catch (\Exception $e) {
            $this->logEntry($productType->id, $productType->image ?? 'غير معروف', null, $userId, 'فشل', $e->getMessage());
            $this->failedCount++;
            Log::error('Error processing product type image', [
                'product_type_id' => $productType->id,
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

        // إذا كان المسار يبدأ بـ products/ فهو في Storage
        if (str_starts_with($imagePath, 'products/')) {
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
    private function logEntry(int $productTypeId, ?string $oldPath, ?string $newPath, int $userId, string $status, string $notes): void
    {
        $this->logEntries[] = [
            'product_type_id' => $productTypeId,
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
        $logDirectory = storage_path('logs/product-types-reorganization');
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
