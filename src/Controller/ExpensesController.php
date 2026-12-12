<?php

namespace App\Controller;

use App\Entity\Expenses;
use App\Repository\CategoriesRepository;
use App\Repository\ExpensesRepository;
use App\Repository\UsersRepository;
use App\Service\JwtService;
use App\Service\ListConfig;
use App\Service\ListQueryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/expenses")
 */
class ExpensesController extends AbstractController
{

    private $expensesRepository;
    private $usersRepository;
    private $categoriesRepository;
    private $jwtService;
    private $listQuery;

    public function __construct(ExpensesRepository $expensesRepository,
         UsersRepository $usersRepository,
         CategoriesRepository $categoriesRepository,
         JwtService $jwtService,
         ListQueryService $listQuery)
    {
        //header("Access-Control-Allow-Origin: *");
        $this->expensesRepository = $expensesRepository;
        $this->usersRepository = $usersRepository;
        $this->categoriesRepository = $categoriesRepository;
        $this->jwtService = $jwtService;
        $this->listQuery = $listQuery;
    }

    /**
     * @Route("/", name="expenses_index", methods={"GET"})
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        $result = $this->listQuery->paginate(
            $request,
            Expenses::class,
            ListConfig::expenses(),
            ['e.user' => $user->getId()]
        );

        return new JsonResponse([
            'total' => $result['total'],
            'limit' => $result['limit'],
            'offset' => $result['offset'],
            'items' => $this->serializeExpenses($result['items'], false),
        ], Response::HTTP_OK);
    }

    /**
     * @Route("/add", name="add_expense", methods={"POST"})
     */
    public function addExpense(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $userId = $user->getId();
        $user = $this->usersRepository->find($userId);
        $category = $this->categoriesRepository->find($data['category']);

        $expense =  new Expenses();
        $entityManager = $this->getDoctrine()->getManager();  

        $expense->setUser($user);
        $expense->setQty($data['qty']);
        $expense->setNotes($data['notes']);
        $expense->setCategory($category);
        $expense->setDateTime(new \DateTime($data['date_time']));

        $entityManager->persist($expense);
        $entityManager->flush();

        return new JsonResponse($expense->getId(), Response::HTTP_OK);
    }

    /**
     * @Route("/{id}", name="get_one_expense", methods={"GET"})
     */
    public function getOneExpense($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $expense = $this->expensesRepository->findOneBy(['id' => $id]);
        
        $data = [
            'id' => $expense->getId(),
            'qty' => $expense->getQty(),
            'date_time' => $expense->getDateTime()->format('Y-m-d H:i:s'),
            'notes' => $expense->getNotes(),
            'user' => $expense->getUser()->getId(),
            'category' => $expense->getCategory()->getId()
        ];

        return new JsonResponse($data, Response::HTTP_OK);
    }

    /**
     * @Route("/update/{id}", name="update_expense", methods={"PATCH"})
     */
    public function updateExpense($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $entityManager = $this->getDoctrine()->getManager();
        $expense = $entityManager->getRepository(Expenses::class)->find($id);
        $category = $this->categoriesRepository->find($data['category']);
        
        $expense->setQty($data['qty']);
        $expense->setNotes($data['notes']);
        $expense->setCategory($category);
        $expense->setDateTime(new \DateTime($data['date_time']));

        $entityManager->flush();

        return new JsonResponse($expense->getId(), Response::HTTP_OK);
    }

    /**
     * @Route("/delete/{id}", name="delete_expense", methods={"DELETE"})
     */
    public function deleteExpense($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $entityManager = $this->getDoctrine()->getManager();
        $expense = $entityManager->getRepository(Expenses::class)->find($id);
  
        $entityManager->remove($expense);
        $entityManager->flush();

        return new JsonResponse('deleted', Response::HTTP_OK);
    }

    /**
     * @Route("/category/{id}", name="get_category_expenses", methods={"GET"})
     */
    public function getCategoryExpenses($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        $result = $this->listQuery->paginate(
            $request,
            Expenses::class,
            ListConfig::expenses(),
            ['e.user' => $user->getId(), 'e.category' => $id]
        );

        return new JsonResponse([
            'total' => $result['total'],
            'limit' => $result['limit'],
            'offset' => $result['offset'],
            'items' => $this->serializeExpenses($result['items'], true),
        ], Response::HTTP_OK);
    }

    /**
     * @Route("/user/{id}", name="get_user_expenses", methods={"GET"})
     */
    public function getUserExpenses($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        if ($user->getId() != $id) {
            return new JsonResponse(null, Response::HTTP_OK);
        }

        $result = $this->listQuery->paginate(
            $request,
            Expenses::class,
            ListConfig::expenses(),
            ['e.user' => $id]
        );

        return new JsonResponse([
            'total' => $result['total'],
            'limit' => $result['limit'],
            'offset' => $result['offset'],
            'items' => $this->serializeExpenses($result['items'], true),
        ], Response::HTTP_OK);
    }

    /**
     * @Route("/user/{id}/count", name="get_user_expenses_count", methods={"GET"})
     */
    public function getUserExpenses_count($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        if ($user->getId() != $id) {
            return new JsonResponse(null, Response::HTTP_OK);
        }

        $count = $this->listQuery->count(
            $request,
            Expenses::class,
            ListConfig::expenses(),
            ['e.user' => $id]
        );

        return new JsonResponse($count, Response::HTTP_OK);
    }

    /**
     * @Route("/category/{id}/count", name="get_category_expenses_count", methods={"GET"})
     */
    public function getCategoryExpenses_count($id, Request $request): JsonResponse
    {
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }

        $count = $this->listQuery->count(
            $request,
            Expenses::class,
            ListConfig::expenses(),
            ['e.user' => $user->getId(), 'e.category' => $id]
        );

        return new JsonResponse($count, Response::HTTP_OK);
    }

    /**
     * @param Expenses[] $expenses
     */
    private function serializeExpenses(array $expenses, bool $withNames): array
    {
        $items = [];
        foreach ($expenses as $expense) {
            $items[] = [
                'id' => $expense->getId(),
                'qty' => $expense->getQty(),
                'date_time' => $expense->getDateTime()->format('Y-m-d H:i:s'),
                'notes' => $expense->getNotes(),
                'user' => $withNames
                    ? $expense->getUser()->getUsername()
                    : $expense->getUser()->getId(),
                'category' => $withNames
                    ? $expense->getCategory()->getName()
                    : $expense->getCategory()->getId(),
            ];
        }

        return $items;
    }

}
