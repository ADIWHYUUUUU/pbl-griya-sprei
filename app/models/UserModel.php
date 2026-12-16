<?php

class UserModel
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }


    // =========================
    // CARI USER BERDASARKAN EMAIL
    // =========================
    public function findByEmail($email)
    {
        $sql = '
            SELECT *
            FROM "user"
            WHERE email = :email
            LIMIT 1
        ';

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':email' => $email
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getShippingAddress(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(alamat_pengiriman, \'\') AS alamat,
                    COALESCE(catatan_alamat, \'\') AS catatan
             FROM "user"
             WHERE id_user = :id_user'
        );
        $statement->execute([':id_user' => $userId]);
        $address = $statement->fetch(PDO::FETCH_ASSOC);
        if ($address === false) {
            throw new UnexpectedValueException('Akun customer tidak ditemukan.');
        }

        return $address;
    }

    public function updateShippingAddress(int $userId, string $address, string $note): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET alamat_pengiriman = :alamat_pengiriman,
                 catatan_alamat = :catatan_alamat
             WHERE id_user = :id_user'
        );
        $statement->execute([
            ':alamat_pengiriman' => $address,
            ':catatan_alamat' => $note,
            ':id_user' => $userId,
        ]);

        if ($statement->rowCount() !== 1) {
            throw new UnexpectedValueException('Alamat akun customer gagal diperbarui.');
        }
    }


    // =========================
    // TAMBAH USER
    // =========================
    public function createUser($data)
    {
        /*
         * Akun yang dibuat melalui register
         * SELALU memiliki role = user.
         *
         * Admin dibuat melalui alur terpisah.
         */

        $sql = "
            INSERT INTO \"user\"
            (
                nama,
                email,
                password,
                no_hp,
                role,
                created_at
            )
            VALUES
            (
                :nama,
                :email,
                :password,
                :no_hp,
                'CUSTOMER',
                CURRENT_TIMESTAMP
            )
            RETURNING id_user
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':nama'     => $data['nama'],
            ':email'    => $data['email'],
            ':password' => $data['password'],
            ':no_hp'    => $data['no_hp']
        ]);

        return $stmt->fetchColumn();
    }


    public function createAdmin($data)
    {
        $sql = '
            INSERT INTO "user" (nama, email, password, no_hp, role, created_at)
            VALUES (:nama, :email, :password, :no_hp, \'ADMIN\', CURRENT_TIMESTAMP)
            RETURNING id_user
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nama' => $data['nama'],
            ':email' => $data['email'],
            ':password' => $data['password'],
            ':no_hp' => $data['no_hp']
        ]);

        return $stmt->fetchColumn();
    }


    // =========================
    // CEK EMAIL SUDAH TERDAFTAR
    // =========================
    public function emailExists($email)
    {
        $sql = '
            SELECT COUNT(*)
            FROM "user"
            WHERE email = :email
        ';

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':email' => $email
        ]);

        return $stmt->fetchColumn() > 0;
    }
}