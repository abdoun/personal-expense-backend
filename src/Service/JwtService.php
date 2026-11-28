<?php

namespace App\Service;

use App\Entity\Users;
use App\Repository\UsersRepository;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\HttpFoundation\Request;

class JwtService
{
    private const ALGORITHM = 'HS256';
    private const TTL = 3600;

    private $usersRepository;
    private $secret;

    public function __construct(UsersRepository $usersRepository)
    {
        $this->usersRepository = $usersRepository;
        $this->secret = $_SERVER['JWT_SECRET'] ?? $_ENV['JWT_SECRET'] ?? '';

        if ($this->secret === '') {
            throw new \RuntimeException('JWT_SECRET is not configured. Set it in .env.local.');
        }
    }

    public function createToken(Users $user): string
    {
        $now = time();

        return JWT::encode([
            'iat' => $now,
            'exp' => $now + self::TTL,
            'sub' => $user->getId(),
            'username' => $user->getUsername(),
        ], $this->secret, self::ALGORITHM);
    }

    public function getUserFromRequest(Request $request): ?Users
    {
        $header = $request->headers->get('Authorization', '');

        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return null;
        }

        try {
            $payload = JWT::decode($matches[1], new Key($this->secret, self::ALGORITHM));
        } catch (\Throwable $e) {
            return null;
        }

        if (!isset($payload->sub) || !is_numeric($payload->sub)) {
            return null;
        }

        $user = $this->usersRepository->find((int) $payload->sub);

        if ($user === null || !$user->getActive()) {
            return null;
        }

        return $user;
    }
}
