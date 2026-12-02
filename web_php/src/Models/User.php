<?php

declare(strict_types=1);

namespace App\Models;

abstract class User
{
    private string $id;
    private string $name;
    private string $email;
    private string $password;

    public function __construct(string $id, string $name, string $email, string $password)
    {
        $this->id = $id;
        $this->name = $name;
        $this->email = $email;
        $this->password = $password;
    }

    public function login(string $email, string $password): bool
    {
        if (strcasecmp($this->email, trim($email)) !== 0) {
            return false;
        }

        if (password_get_info($this->password)['algo'] !== null) {
            return password_verify($password, $this->password);
        }

        return hash_equals($this->password, $password);
    }

    abstract public function getRole(): string;

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }
}
