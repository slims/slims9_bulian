<?php
/**
 * @author Drajat Hasan
 * @email drajathasan20@gmail.com
 * @create date 2022-11-01 10:16:14
 * @modify date 2023-08-17 18:53:15
 * @license GPLv3
 * @desc [description]
 */

namespace SLiMS\Filesystems\Providers;

use closure;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToWriteFile;
use SLiMS\Filesystems\{ForbiddenFile,Guard,Utils,Stream};
use utility;

class Local extends Contract
{
    use Guard,Utils,Stream;
    
    private $uploadedFile = '';
    private $uploadStatus = true;
    
    /**
     * Define adapter and filesystem
     *
     * @param string $root
     */
    public function __construct(string $root, string $diskName)
    {
        $this->adapter = new LocalFilesystemAdapter($root, visibility: PortableVisibilityConverter::fromArray(permissionMap: [], defaultForDirectories: 'public'));
        $this->filesystem = new Filesystem($this->adapter);
        $this->diskName = $diskName;
        $this->path = $root;
    }

    /**
     * Upload file process with stream
     *
     * @param string $fileToUpload
     * @param closure $validation
     * @return object
     */
    public function upload(string $fileToUpload, closure $validation)
    {
        try {
            // refuse executable files before anything touches the disk
            $originalName = $_FILES[$fileToUpload]['name'] ?? '';
            if (ForbiddenFile::matches($originalName)) {
                $this->uploadStatus = false;
                $this->error = str_replace('{extension}', $this->getExt($fileToUpload), __('Extension {extension} is not allowed!'));
                return $this;
            }

            // create new random file name
            $this->uploadedFile = md5(date('this') . utility::createRandomString(64)) . $this->getExt($fileToUpload);

            // file resource
            $resource = fopen($_FILES[$fileToUpload]['tmp_name'], 'r');

            // Write file 
            $this->filesystem->writeStream($this->uploadedFile, $resource);

            // Make a validation. A refused file must not stay on the disk,
            // also when the validation itself stops with an error
            $validated = false;
            try {
                $validation($this);
                $validated = $this->uploadStatus;
            } finally {
                if (is_resource($resource)) fclose($resource);
                if (!$validated) $this->filesystem->delete($this->uploadedFile);
            }

        } catch (FilesystemException | UnableToWriteFile $e) {
            $this->uploadStatus = false;
            $this->error = $e->getMessage();
        }
        
        return $this;
    }

    /**
     * Rename uploaded file with new name
     *
     * @param string $newName
     * @return object
     */
    public function as(string $newName)
    {
        if ($this->uploadStatus)
        {
            try {
                $this->filesystem->move($this->uploadedFile, $newName . $this->getExt($this->uploadedFile));
                $this->uploadedFile = $newName . $this->getExt($this->uploadedFile);
            } catch (FilesystemException $e) {
                // the target can not be written: do not leave the file behind
                $this->uploadStatus = false;
                $this->error = $e->getMessage();
                $this->filesystem->delete($this->uploadedFile);
            }
        }
        
        return $this;
    }
}
