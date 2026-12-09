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
        $offers = $this->catalogTypesSql();
        $products = $this->productsWithDefaultSizeSql();
        $stmt = $this->pdo->query(
            "SELECT p.*, COALESCE(v.kategori, '[]'::json) AS kategori_jual_json
             FROM ($products) AS p
             LEFT JOIN (
                 SELECT id_produk, json_agg(kategori_jual ORDER BY kategori_jual) AS kategori
                 FROM ($offers) AS penawaran GROUP BY id_produk
             ) AS v USING (id_produk)
             ORDER BY p.id_produk DESC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFeaturedProducts()
    {
        $offers = $this->catalogTypesSql();
        $stmt = $this->pdo->query(
            "WITH catalog_products AS (
                SELECT p.id_produk,
                       p.nama_produk AS name,
                       MIN(offer.harga_jual) AS price,
                       p.gambar_produk AS image,
                       p.deskripsi AS description,
                       p.jumlah_terjual
                FROM public.produk AS p
                JOIN ($offers) AS offer USING (id_produk)
                WHERE p.jumlah_terjual > 0
                GROUP BY p.id_produk, p.nama_produk, p.gambar_produk,
                         p.deskripsi, p.jumlah_terjual
             ), ranked_products AS (
                SELECT ROW_NUMBER() OVER (
                           ORDER BY jumlah_terjual DESC, id_produk DESC
                       ) AS urutan,
                       id_produk,
                       name,
                       price,
                       image,
                       description
                FROM catalog_products
             )
             SELECT urutan, 'Terlaris'::text AS tag, id_produk,
                    name, price, image, description
             FROM ranked_products
             WHERE urutan <= 4
             ORDER BY urutan"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================
    // READ - AMBIL PRODUK BERDASARKAN ID
    // =========================================
    public function getProductById($id, ?string $category = null)
    {
        if ($category !== null) {
            $statement = $this->pdo->prepare(
                $this->catalogOffersSql() . ' WHERE p.id_produk = :id AND v.kategori_jual = :kategori'
            );
            $statement->execute([':id' => $id, ':kategori' => $category]);
            $product = $statement->fetch(PDO::FETCH_ASSOC);

            return $product === false ? false : $this->applyCatalogOffer($product);
        }

        $products = $this->productsWithDefaultSizeSql();
        $stmt = $this->pdo->prepare(
            "SELECT * FROM ($products) AS p WHERE p.id_produk = :id_produk"
        );

        $stmt->execute([
            ':id_produk' => $id
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function productsWithDefaultSizeSql(): string
    {
        return "SELECT p.*,
                       COALESCE(u.kategori_jual, 'SPREI') AS kategori_produk,
                       COALESCE(u.harga_jual, 0) AS harga_dasar,
                       COALESCE(u.panjang_kasur, p.panjang_sarung_bantal_standar,
                           p.panjang_sarung_guling_standar) AS panjang_default,
                       COALESCE(u.lebar_kasur, p.lebar_sarung_bantal_standar,
                           p.lebar_sarung_guling_standar) AS lebar_default
                FROM public.v_produk AS p
                LEFT JOIN LATERAL (
                    SELECT o.kategori_jual, o.harga_jual, o.panjang_kasur, o.lebar_kasur
                    FROM public.v_penawaran_produk AS o
                    WHERE o.id_produk = p.id_produk
                    ORDER BY CASE o.kategori_jual
                        WHEN 'SPREI' THEN 1 WHEN 'BED_COVER' THEN 2
                        WHEN 'SPREI_BED_COVER' THEN 3 ELSE 4 END
                    LIMIT 1
                ) AS u ON TRUE";
    }

    public function getCatalogProductTypes(int $id): array
    {
        $offers = $this->catalogTypesSql();
        $statement = $this->pdo->prepare(
            "SELECT kategori_jual AS kategori_produk
             FROM ($offers) AS penawaran
             WHERE id_produk = :id
             ORDER BY CASE kategori_jual
                 WHEN 'SPREI' THEN 1 WHEN 'BED_COVER' THEN 2
                 WHEN 'SPREI_BED_COVER' THEN 3 ELSE 4 END"
        );
        $statement->execute([':id' => $id]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCatalogOffers(): array
    {
        $statement = $this->pdo->query($this->catalogOffersSql() . ' ORDER BY p.id_produk DESC, v.kategori_jual');

        return array_map([$this, 'applyCatalogOffer'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function catalogOffersSql(): string
    {
        $offers = $this->catalogTypesSql();

        return "SELECT p.*, v.kategori_jual, v.harga_jual,
                       v.panjang_kasur AS panjang_default, v.lebar_kasur AS lebar_default
                FROM public.v_produk AS p
                JOIN ($offers) AS v USING (id_produk)";
    }

    private function catalogTypesSql(): string
    {
        return 'SELECT id_produk, kategori_jual, harga_jual, panjang_kasur, lebar_kasur
                FROM public.v_penawaran_produk';
    }

    private function applyCatalogOffer(array $product): array
    {
        $product['kategori_produk'] = $product['kategori_jual'];
        $product['harga_dasar'] = $product['harga_jual'];
        if ($product['kategori_jual'] === 'SARUNG_BANTAL_GULING') {
            $product['panjang_default'] = $product['panjang_sarung_bantal_standar'] ?? $product['panjang_sarung_guling_standar'];
            $product['lebar_default'] = $product['lebar_sarung_bantal_standar'] ?? $product['lebar_sarung_guling_standar'];
            $product['tinggi_standar'] = null;
        }

        return $product;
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

    private function saveSarungSizes(int $productId, array $data): void
    {
        $this->pdo->prepare('DELETE FROM public.produk_ukuran_sarung WHERE id_produk = :id')
            ->execute([':id' => $productId]);

        $insert = $this->pdo->prepare(
            'INSERT INTO public.produk_ukuran_sarung (id_produk, jenis_sarung, panjang, lebar)
             VALUES (:id_produk, :jenis_sarung, :panjang, :lebar)'
        );
        foreach (['BANTAL' => 'bantal', 'GULING' => 'guling'] as $type => $suffix) {
            $length = $data['panjang_sarung_' . $suffix . '_standar'] ?? null;
            $width = $data['lebar_sarung_' . $suffix . '_standar'] ?? null;
            if ($length === null || $width === null) {
                continue;
            }
            $insert->execute([
                ':id_produk' => $productId,
                ':jenis_sarung' => $type,
                ':panjang' => $length,
                ':lebar' => $width,
            ]);
        }
    }

    // =========================================
    // CREATE - TAMBAH PRODUK
    // =========================================
    public function createProduct(array $data, string $photoPath): void
    {
        $sql = "INSERT INTO produk (
                    nama_produk,
                    jenis_kain,
                    motif,
                    tinggi_standar,
                    harga_set_sarung,
                    deskripsi,
                    gambar_produk,
                    tambahan_set_sarung_harga
                )
                VALUES (
                    :nama_produk,
                    :jenis_kain,
                    NULLIF(:motif, ''),
                    :tinggi_standar,
                    :harga_set_sarung,
                    :deskripsi,
                    :gambar_produk,
                    :tambahan_set_sarung_harga
                )";
        $sql .= ' RETURNING id_produk';

        $stmt = $this->pdo->prepare($sql);
        $this->pdo->beginTransaction();

        try {
            $this->executeProductStatement($stmt, [
                ':nama_produk'     => $data['nama_produk'],
                ':jenis_kain'      => $data['jenis_kain'],
                ':motif'           => $data['motif'],
                ':tinggi_standar'  => $data['tinggi_standar'],
                ':harga_set_sarung' => $data['harga_set_sarung'] ?? null,
                ':deskripsi'       => $data['deskripsi'],
                ':gambar_produk'   => $photoPath,
                ':tambahan_set_sarung_harga' => $data['tambahan_set_sarung_harga'],
            ]);
            $productId = (int) $stmt->fetchColumn();
            $this->saveSarungSizes($productId, $data);
            $this->saveProductVariants($productId, $data['variasi']);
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
                    jenis_kain = :jenis_kain,
                    motif = NULLIF(:motif, ''),
                    tinggi_standar = :tinggi_standar,
                    harga_set_sarung = :harga_set_sarung,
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
                ':jenis_kain'      => $data['jenis_kain'],
                ':motif'           => $data['motif'],
                ':tinggi_standar'  => $data['tinggi_standar'],
                ':harga_set_sarung' => $data['harga_set_sarung'] ?? null,
                ':deskripsi'       => $data['deskripsi'],
                ':gambar_produk'   => $data['gambar_produk'],
                ':tambahan_set_sarung_harga' => $data['tambahan_set_sarung_harga'],
            ]);
            $this->saveProductVariants((int) $id, $data['variasi']);
            $this->saveSarungSizes((int) $id, $data);
            $types = array_values(array_unique(array_column($data['variasi'], 'jenis_variasi')));
            $placeholders = implode(', ', array_fill(0, count($types), '?'));
            $removeSql = 'DELETE FROM public.produk_variasi WHERE id_produk = ?';
            if ($types !== []) {
                $removeSql .= " AND jenis_variasi NOT IN ($placeholders)";
            }
            $remove = $this->pdo->prepare($removeSql);
            $remove->execute([$id, ...$types]);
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
