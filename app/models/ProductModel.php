<?php

class ProductModel
{
    private $pdo;

    private function executeProductStatement(PDOStatement $statement, array $parameters): bool
    {
        foreach ($parameters as $name => $value) {
            $type = $value === null
                ? PDO::PARAM_NULL
                : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $statement->bindValue($name, $value, $type);
        }

        return $statement->execute();
    }

    // =========================================
    // CONSTRUCTOR - KONEKSI DATABASE
    // =========================================
    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    // =========================================
    // READ - AMBIL SEMUA PRODUK
    // =========================================
    public function getAllProducts()
    {
        $stmt = $this->pdo->query(
            "SELECT * FROM public.v_produk_ukuran_default ORDER BY id_produk DESC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFeaturedProducts()
    {
        $stmt = $this->pdo->query(
            "SELECT urutan, tag, id_produk, name, price, image, description
             FROM public.v_produk_pilihan
             ORDER BY urutan"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================
    // READ - AMBIL PRODUK BERDASARKAN ID
    // =========================================
    public function getProductById($id)
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM public.v_produk_ukuran_default WHERE id_produk = :id_produk"
        );

        $stmt->execute([
            ':id_produk' => $id
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getProductVariants($id): array
    {
        $statement = $this->pdo->prepare(
            'SELECT jenis_variasi, panjang_kasur, lebar_kasur,
                    panjang_bedcover, lebar_bedcover, isi_sarung, harga
             FROM public.produk_variasi
             WHERE id_produk = :id_produk
             ORDER BY panjang_kasur, lebar_kasur, jenis_variasi'
        );
        $statement->execute([':id_produk' => $id]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function saveProductVariants(int $productId, array $variants): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO public.produk_variasi (
                id_produk, jenis_variasi, panjang_kasur, lebar_kasur,
                panjang_bedcover, lebar_bedcover, isi_sarung, harga
             ) VALUES (
                :id_produk, :jenis_variasi, :panjang_kasur, :lebar_kasur,
                :panjang_bedcover, :lebar_bedcover, :isi_sarung, :harga
             )
             ON CONFLICT (id_produk, jenis_variasi, panjang_kasur, lebar_kasur)
             DO UPDATE SET
                panjang_bedcover = EXCLUDED.panjang_bedcover,
                lebar_bedcover = EXCLUDED.lebar_bedcover,
                isi_sarung = EXCLUDED.isi_sarung,
                harga = EXCLUDED.harga'
        );

        foreach ($variants as $variant) {
            $statement->execute([
                ':id_produk' => $productId,
                ':jenis_variasi' => $variant['jenis_variasi'],
                ':panjang_kasur' => $variant['panjang_kasur'],
                ':lebar_kasur' => $variant['lebar_kasur'],
                ':panjang_bedcover' => $variant['panjang_bedcover'],
                ':lebar_bedcover' => $variant['lebar_bedcover'],
                ':isi_sarung' => $variant['isi_sarung'],
                ':harga' => $variant['harga'],
            ]);
        }
    }

    // =========================================
    // CREATE - TAMBAH PRODUK
    // =========================================
    public function createProducts(array $products, string $photoPath): void
    {
        $sql = "INSERT INTO produk (
                    nama_produk,
                    kategori_produk,
                    jenis_kain,
                    motif,
                    tinggi_standar,
                    panjang_sarung_bantal_standar,
                    lebar_sarung_bantal_standar,
                    panjang_sarung_guling_standar,
                    lebar_sarung_guling_standar,
                    harga_dasar,
                    stok,
                    deskripsi,
                    gambar_produk,
                    tambahan_set_sarung_harga
                )
                VALUES (
                    :nama_produk,
                    :kategori_produk,
                    :jenis_kain,
                    NULLIF(:motif, ''),
                    :tinggi_standar,
                    :panjang_sarung_bantal_standar,
                    :lebar_sarung_bantal_standar,
                    :panjang_sarung_guling_standar,
                    :lebar_sarung_guling_standar,
                    :harga_dasar,
                    :stok,
                    :deskripsi,
                    :gambar_produk,
                    :tambahan_set_sarung_harga
                )";
        $sql .= ' RETURNING id_produk';

        $stmt = $this->pdo->prepare($sql);
        $this->pdo->beginTransaction();

        try {
            foreach ($products as $data) {
                $this->executeProductStatement($stmt, [
                    ':nama_produk'     => $data['nama_produk'],
                    ':kategori_produk' => $data['kategori_produk'],
                    ':jenis_kain'      => $data['jenis_kain'],
                    ':motif'           => $data['motif'],
                    ':tinggi_standar'  => $data['tinggi_standar'],
                    ':panjang_sarung_bantal_standar' => $data['panjang_sarung_bantal_standar'] ?? null,
                    ':lebar_sarung_bantal_standar' => $data['lebar_sarung_bantal_standar'] ?? null,
                    ':panjang_sarung_guling_standar' => $data['panjang_sarung_guling_standar'] ?? null,
                    ':lebar_sarung_guling_standar' => $data['lebar_sarung_guling_standar'] ?? null,
                    ':harga_dasar'     => $data['harga_dasar'],
                    ':stok'            => $data['stok'],
                    ':deskripsi'       => $data['deskripsi'],
                    ':gambar_produk'   => $photoPath,
                    ':tambahan_set_sarung_harga' => $data['tambahan_set_sarung_harga'],
                ]);
                $productId = (int) $stmt->fetchColumn();
                $this->saveProductVariants($productId, $data['variasi']);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    // =========================================
    // UPDATE - EDIT PRODUK + GAMBAR
    // =========================================
    public function updateProduct($id, $data)
    {
        $sql = "UPDATE produk SET
                    nama_produk = :nama_produk,
                    kategori_produk = :kategori_produk,
                    jenis_kain = :jenis_kain,
                    motif = NULLIF(:motif, ''),
                    tinggi_standar = :tinggi_standar,
                    panjang_sarung_bantal_standar = :panjang_sarung_bantal_standar,
                    lebar_sarung_bantal_standar = :lebar_sarung_bantal_standar,
                    panjang_sarung_guling_standar = :panjang_sarung_guling_standar,
                    lebar_sarung_guling_standar = :lebar_sarung_guling_standar,
                    harga_dasar = :harga_dasar,
                    stok = :stok,
                    deskripsi = :deskripsi,
                    gambar_produk = :gambar_produk,
                    tambahan_set_sarung_harga = :tambahan_set_sarung_harga
                WHERE id_produk = :id_produk";

        $stmt = $this->pdo->prepare($sql);
        $this->pdo->beginTransaction();

        try {
            $this->executeProductStatement($stmt, [
                ':id_produk'       => $id,
                ':nama_produk'     => $data['nama_produk'],
                ':kategori_produk' => $data['kategori_produk'],
                ':jenis_kain'      => $data['jenis_kain'],
                ':motif'           => $data['motif'],
                ':tinggi_standar'  => $data['tinggi_standar'],
                ':panjang_sarung_bantal_standar' => $data['panjang_sarung_bantal_standar'] ?? null,
                ':lebar_sarung_bantal_standar' => $data['lebar_sarung_bantal_standar'] ?? null,
                ':panjang_sarung_guling_standar' => $data['panjang_sarung_guling_standar'] ?? null,
                ':lebar_sarung_guling_standar' => $data['lebar_sarung_guling_standar'] ?? null,
                ':harga_dasar'     => $data['harga_dasar'],
                ':stok'            => $data['stok'],
                ':deskripsi'       => $data['deskripsi'],
                ':gambar_produk'   => $data['gambar_produk'],
                ':tambahan_set_sarung_harga' => $data['tambahan_set_sarung_harga'],
            ]);
            $this->saveProductVariants((int) $id, $data['variasi']);
            $this->pdo->commit();

            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    // =========================================
    // DELETE - HAPUS PRODUK
    // =========================================
    public function deleteProduct($id)
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM produk WHERE id_produk = :id_produk RETURNING gambar_produk"
        );

        $stmt->execute([
            ':id_produk' => $id
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function hasProductImage(string $path): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM produk WHERE gambar_produk = :path LIMIT 1');
        $stmt->execute([':path' => $path]);

        return $stmt->fetchColumn() !== false;
    }
}
