<?php
/**
 * @author Drajat Hasan
 * @email drajathasan20@gmail.com
 * @create date 2022-11-01 12:06:21
 * @modify date 2023-01-01 21:26:13
 * @license GPLv3
 * @desc [description]
 */

namespace SLiMS\Filesystems;

use League\MimeTypeDetection\ExtensionMimeTypeDetector;

trait Guard
{
    /**
     * Check if mime is allowed or not
     *
     * @param array $allowedMime
     * @return boolean
     */
    public function isMimeAllowed(array $allowedMime = [])
    {
        if (!$this->uploadStatus) return false;
        
        $detector = new ExtensionMimeTypeDetector();
        $this->uploadStatus = in_array($detector->detectMimeTypeFromPath($this->path . $this->uploadedFile), ($allowedMime ? $allowedMime : config('mimetype')));

        if (!$this->uploadStatus) $this->error = str_replace('{mime}', $detector->detectMimeTypeFromPath($this->path . $this->uploadedFile), __('Mime {mime} is not allowed!'));

        return $this->uploadStatus;
    }

    /**
     * Check if extension is allowed or not
     *
     * @param array $allowedExtension
     * @return boolean
     */
    public function isExtensionAllowed(array $allowedExtension = [])
    {
        if (!$this->uploadStatus) return false;

        // A phone or a desktop sends the extension in whatever case the user typed,
        // so compare both sides without case. .PDF and .pdf are the same file type.
        $extension = strtolower((string)$this->getExt($this->path . $this->uploadedFile));
        $allowed = array_map('strtolower', $allowedExtension ? $allowedExtension : config('allowed_file_att'));

        $this->uploadStatus = in_array($extension, $allowed, true);

        if (!$this->uploadStatus) $this->error = str_replace('{extension}', $this->getExt($this->path . $this->uploadedFile), __('Extension {extension} is not allowed!'));

        return $this->uploadStatus;
    }

    /**
     * Read the EXIF orientation of an uploaded photo
     *
     * The tag describes how the camera was held, not how the pixels are stored:
     * a photo taken with the phone upright is saved sideways and relies on this
     * tag to be shown upright. Re-encoding the image below drops the tag, so the
     * rotation has to be applied first.
     *
     * @param string $file_path
     * @return int 1 when there is no usable orientation
     */
    protected function getExifOrientation(string $file_path)
    {
        if (!function_exists('exif_read_data')) return 1;

        $exif = @exif_read_data($file_path);
        if (!is_array($exif) || !isset($exif['Orientation'])) return 1;

        $orientation = (int)$exif['Orientation'];

        return in_array($orientation, [1, 3, 6, 8], true) ? $orientation : 1;
    }

    /**
     * Rotate an image resource so it is upright according to its EXIF orientation
     *
     * Values 3, 6 and 8 cover the rotations a camera writes; the mirrored values
     * (2, 4, 5, 7) are rare and are left as they are.
     *
     * @param \GdImage|resource $image
     * @param int $orientation
     * @return \GdImage|resource
     */
    protected function rotateToExifOrientation($image, int $orientation)
    {
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? null;
        if ($angle === null) return $image;

        // imagerotate() counts counter-clockwise, so -90 turns the image clockwise
        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated === false) return $image;

        imagedestroy($image);

        return $rotated;
    }

    /**
     * File size limit check
     *
     * @param int|string $maxSize
     * @return boolean
     */
    public function isLimitExceeded($maxSize)
    {
        if (!$this->uploadStatus) return false;
        
        $this->uploadStatus = $maxSize > $this->getSize($this->uploadedFile);

        if (!$this->uploadStatus) $this->error = str_replace(['{fileSize}','{maxSize}'], [$this->toUnitSize($this->getSize($this->uploadedFile)), $this->toUnitSize($maxSize)], __('Size {fileSize} greater than {maxSize}.'));

        return $this->uploadStatus;
    }

    /**
     * File image check
     * @return boolean
     */
    public function isImageFile()
    {
        if (!$this->uploadStatus) return false;
        // getimagesize() is always available, exif_imagetype() needs an optional extension
        $this->uploadStatus = @getimagesize($this->path.$this->uploadedFile) !== false;
        if (!$this->uploadStatus) {
            $this->error =  __('Wrong image filetype.');
        }
        return $this->uploadStatus;
    }

    /**
     * Sanitize image by regenerating it using PHP-GD
     * to clean potential data tampering or embedded scripts.
     * @return boolean
     */
    public function sanitizeImageWithGD()
    {
        if (!$this->uploadStatus) return false;

        $file_path = $this->path . $this->uploadedFile;
        $mime = mime_content_type($file_path);
        $img = false;

        if (!extension_loaded('gd')) {
            $this->uploadStatus = false;
            $this->error = __('PHP GD extension is not loaded, image sanitization failed.');
            return $this->uploadStatus;
        }

        switch ($mime) {
            case 'image/jpeg':
            case 'image/jpg':
                $img = @imagecreatefromjpeg($file_path);
                if ($img) {
                    $img = $this->rotateToExifOrientation($img, $this->getExifOrientation($file_path));
                    imagejpeg($img, $file_path, 90);
                }
                break;
            case 'image/png':
                $img = @imagecreatefrompng($file_path);
                if ($img) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                    imagepng($img, $file_path, 9);
                }
                break;
            case 'image/gif':
                $img = @imagecreatefromgif($file_path);
                if ($img) {
                    imagegif($img, $file_path);
                }
                break;
            default:
                // GD can not redraw other types (such as .ico), but it must still be an image
                return $this->isImageFile();
        }

        if ($img === false) {
             $this->uploadStatus = false;
             $this->error = __('Failed to process image with GD (possible data tampering or invalid file structure).');
             return $this->uploadStatus;
        }

        if (isset($img)) {
            imagedestroy($img);
        }

        return $this->uploadStatus;
    }

    /**
     * get upload status
     *
     * @return boolean
     */
    public function isValid()
    {
        return $this->uploadStatus;
    }

    /**
     * Destroy uploaded file
     * if file have invalid condition
     *
     * @return void
     */
    public function destroyIfFailed()
    {
        if (!$this->uploadStatus) $this->filesystem->delete($this->uploadedFile);
    }
}