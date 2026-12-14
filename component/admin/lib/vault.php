<?php
namespace LX;

// Callers hold the workspace write lock. Separate keys and authenticated headers
// prevent swapping Square and messaging files. Keep the original Square format.
final class Vault {
    private string $file;
    private string $key;
    private string $header;
    public function __construct(private string $dir,string $name) {
        $this->file=$dir.'/'.strtolower($name).'.bin';
        $this->key=$dir.'/'.strtolower($name).'.key';
        $this->header='LocationXpress-'.$name.'-v1';
    }
    private function key():string {
        if (!is_file($this->key) || strlen($key=file_get_contents($this->key))!==32)
            throw new \RuntimeException('Clé de configuration indisponible.');
        return $key;
    }
    public function read(array $default=[]):array {
        if (!is_file($this->file)) return $default;
        $raw=file_get_contents($this->file);
        if (strlen($raw)<30) throw new \RuntimeException('Configuration incomplète.');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,
            substr($raw,0,12),substr($raw,12,16),$this->header);
        if ($plain===false) throw new \RuntimeException('Configuration illisible.');
        return json_decode($plain,true,32,JSON_THROW_ON_ERROR);
    }
    public function write(array $data):void {
        if (!is_file($this->key)) $this->atomic($this->key,random_bytes(32));
        $iv=random_bytes(12);
        $cipher=openssl_encrypt(json_encode($data,JSON_THROW_ON_ERROR),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,
            $iv,$tag,$this->header);
        if (!$cipher) throw new \RuntimeException('Chiffrement indisponible.');
        $this->atomic($this->file,$iv.$tag.$cipher);
    }
    private function atomic(string $path,string $bytes):void {
        $tmp=tempnam($this->dir,'lx-');
        if (!$tmp || !chmod($tmp,0600) || file_put_contents($tmp,$bytes)!==strlen($bytes) || !rename($tmp,$path))
            throw new \RuntimeException('Écriture de la configuration impossible.');
    }
}
