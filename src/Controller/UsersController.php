<?php

namespace App\Controller;

use App\Entity\Categories;
use App\Entity\Expenses;
use App\Entity\Users;
use App\Repository\UsersRepository;
use App\Service\JwtService;
use App\Service\ListConfig;
use App\Service\ListQueryService;
use App\Service\CaptchaService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/users")
 */
class UsersController extends AbstractController
{

    private $usersRepository;
    private $jwtService;
    private $listQuery;
    private $captchaService;

    public function __construct(UsersRepository $usersRepository, JwtService $jwtService, ListQueryService $listQuery, CaptchaService $captchaService)
    {
        /* header("Access-Control-Allow-Origin: *");
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET,POST,OPTIONS,DELETE,PUT');
        header("Allow: GET, POST, OPTIONS, PUT, DELETE");
        header ("Access-Control-Expose-Headers: Content-Length, X-JSON");
        header('Access-Control-Allow-Headers: *, origin, content-type, accept');
        header('Access-Control-Max-Age: 86400');
        header('Content-Type: application/json'); */
        $this->usersRepository = $usersRepository;
        $this->jwtService = $jwtService;
        $this->listQuery = $listQuery;
        $this->captchaService = $captchaService;
    }

    /**
     * @Route("/", name="users_index", methods={"GET"})
     */
    public function index(Request $request): JsonResponse
    {
        $authenticatedUser = $this->jwtService->getUserFromRequest($request);

        if ($authenticatedUser === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        $result = $this->listQuery->paginate($request, Users::class, ListConfig::users());
        $items = [];
        foreach ($result['items'] as $user) {
            $items[] = [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'username' => $user->getUsername(),
                'active' => $user->getActive(),
                'notes' => $user->getNotes(),
                'categories' => $this->getCategoryByUser($user->getId())
            ];
        }

        return new JsonResponse([
            'total' => $result['total'],
            'limit' => $result['limit'],
            'offset' => $result['offset'],
            'items' => $items,
        ], Response::HTTP_OK);
    }

    /**
     * @Route("/login", name="users_login", methods={"GET"})
     */
    public function login(): Response
    {        
        return new response('<form method="post" action="http://personal-expense.local/users/signin"><input type="text" name="username" /><input type="password" name="password" /><input type="submit"></form>');
    }
    
    /**
     * @Route("/captcha", name="user_captcha", methods={"GET"})
     */
    public function captcha(): JsonResponse
    {
        return new JsonResponse($this->captchaService->generate(), Response::HTTP_OK);
    }

    /**
     * @Route("/signup", name="user_signup", methods={"POST"})
     */
    public function signup(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $username = $data['username'] ?? $request->get('username');
        $password = $data['password'] ?? $request->get('password');
        $email = $data['email'] ?? $request->get('email');
        $notes = $data['notes'] ?? null;
        $captchaId = $data['captcha_id'] ?? $request->get('captcha_id');
        $captchaAnswer = $data['captcha_answer'] ?? $request->get('captcha_answer');

        if (!$this->captchaService->verify($captchaId, $captchaAnswer)) {
            return new JsonResponse(['error' => 'captcha_invalid'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$username || !$password || !$email) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        if ($this->usersRepository->findOneBy(['username' => $username]) !== null
            || $this->usersRepository->findOneBy(['email' => $email]) !== null) {
            return new JsonResponse(null, Response::HTTP_CONFLICT);
        }

        $user = new Users();
        $user->setUsername($username);
        $user->setPassword(password_hash($password, PASSWORD_BCRYPT));
        $user->setEmail($email);
        $user->setActive(true);
        if ($notes !== null) {
            $user->setNotes($notes);
        }

        $entityManager = $this->getDoctrine()->getManager();
        $entityManager->persist($user);
        $entityManager->flush();

        return new JsonResponse(['id' => $user->getId()], Response::HTTP_CREATED);
    }

    /**
     * @Route("/signin", name="user_signin", methods={"POST"})
     */
    public function signin(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $username = $data['username'] ?? $request->get('username');
        $password = $data['password'] ?? $request->get('password');
        $captchaId = $data['captcha_id'] ?? $request->get('captcha_id');
        $captchaAnswer = $data['captcha_answer'] ?? $request->get('captcha_answer');

        if (!$this->captchaService->verify($captchaId, $captchaAnswer)) {
            return new JsonResponse(['error' => 'captcha_invalid'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $this->authenticate($username, $password);

        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse([
            'token' => $this->jwtService->createToken($user),
            'expires_in' => 3600,
        ], Response::HTTP_OK);
    }

    /**
     * @Route("/password", name="change_password", methods={"PATCH"})
     */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);

        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $currentPassword = $data['current_password'] ?? $request->get('current_password');
        $newPassword = $data['new_password'] ?? $request->get('new_password');

        if (!$currentPassword || !$newPassword) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        if (!$this->verifyPassword($user, $currentPassword)) {
            return new JsonResponse(null, Response::HTTP_FORBIDDEN);
        }

        $user->setPassword(password_hash($newPassword, PASSWORD_BCRYPT));
        $this->getDoctrine()->getManager()->flush();

        return new JsonResponse(['id' => $user->getId()], Response::HTTP_OK);
    }

    /**
     * @Route("/{id}", name="delete_user", methods={"DELETE"})
     */
    public function deleteUser($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);

        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        if ($user->getId() != $id) {
            return new JsonResponse(null, Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $password = $data['password'] ?? $request->get('password');

        if (!$password) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        if (!$this->verifyPassword($user, $password)) {
            return new JsonResponse(null, Response::HTTP_FORBIDDEN);
        }

        $entityManager = $this->getDoctrine()->getManager();
        foreach ($this->getDoctrine()->getRepository(Expenses::class)->findBy(['user' => $user->getId()]) as $expense) {
            $entityManager->remove($expense);
        }
        foreach ($this->getDoctrine()->getRepository(Categories::class)->findBy(['user' => $user->getId()]) as $category) {
            $entityManager->remove($category);
        }
        $entityManager->remove($user);
        $entityManager->flush();

        return new JsonResponse(['deleted' => (int) $id], Response::HTTP_OK);
    }

    protected function authenticate($username, $password): ?Users
    {
        if ($username === null || $username === '' || $password === null || $password === '') {
            return null;
        }

        $user = $this->usersRepository->findOneBy([
            'username' => $username,
            'active' => 1,
        ]);

        if ($user === null) {
            return null;
        }

        return $this->verifyPassword($user, $password) ? $user : null;
    }

    protected function verifyPassword(Users $user, $password): bool
    {
        $storedHash = $user->getPassword();

        if (password_verify($password, $storedHash)) {
            return true;
        }

        // Existing accounts have md5 hashes; verify once and upgrade them to bcrypt.
        if (preg_match('/^[a-f0-9]{32}$/i', $storedHash) && hash_equals($storedHash, md5($password))) {
            $user->setPassword(password_hash($password, PASSWORD_BCRYPT));
            $this->getDoctrine()->getManager()->flush();

            return true;
        }

        return false;
    }

    /**
     * @Route("/{id}", name="get_one_user", methods={"GET"})
     */
    public function getOneUser($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);

        if ($user === null || $user->getId() != $id) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $user = $this->usersRepository->findOneBy(['id' => $id]);
        /* $categories = $this->getDoctrine()
        ->getRepository(Categories::class)
        ->findBy(['user' => $id]); */
        $cate = $this->getCategoryByUser($id);

        $data = [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'username' => $user->getUsername(),
            'active' => $user->getActive(),
            'notes' => $user->getNotes(),
            'categories' => $cate
        ];

        return new JsonResponse($data, Response::HTTP_OK);
    }

    

    protected function getCategoryByUser($id) 
    {
        $categories = $this->getDoctrine()
        ->getRepository(Categories::class)
        ->findBy(['user' => $id]);
        $cate = [];
        foreach($categories as $category) {
            $cate[] = [
                'id' => $category->getId(),
                'name' => $category->getName(),
                'notes' => $category->getNotes()
            ];
        }
        return $cate;
    }
}
