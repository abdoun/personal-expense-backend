<?php

namespace App\Controller;

use App\Entity\Categories;
use App\Repository\CategoriesRepository;
use App\Repository\UsersRepository;
use App\Service\JwtService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/categories")
 */
class CategoriesController extends AbstractController
{

    private $categoriesRepository;
    private $usersRepository;
    private $jwtService;

    public function __construct(CategoriesRepository $categoriesRepository, UsersRepository $usersRepository, JwtService $jwtService)
    {
        //parent->__construct();
        //header("Access-Control-Allow-Origin: *");
        $this->categoriesRepository = $categoriesRepository;
        $this->usersRepository = $usersRepository;
        $this->jwtService = $jwtService;
    }

    /**
     * @Route("/", name="categories_index", methods={"GET"})
     */
    public function index(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $id = $user->getId();

        $categories = $this->categoriesRepository->findBy(['user'=>$id]);
        $data = [];
        foreach ($categories as $category) {
            $data[] = [
                'id' => $category->getId(),
                'name' => $category->getName(),
                'notes' => $category->getNotes(),
                'user' => $category->getUser()->getId()
            ];
        }

        return new JsonResponse($data, Response::HTTP_OK);
        
    }

    /**
     * @Route("/add", name="add_category", methods={"POST"})
     */
    public function addCategory(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $userId = $user->getId();
        $user = $this->usersRepository->find($userId);

        $category =  new Categories();
        $entityManager = $this->getDoctrine()->getManager();  

        $category->setUser($user);
        $category->setName($data['name']);
        $category->setNotes($data['notes']);

        $entityManager->persist($category);
        $entityManager->flush();

        return new JsonResponse($category->getId(), Response::HTTP_OK);
    }

    /**
     * @Route("/{id}", name="get_one_category", methods={"GET"})
     */
    public function getOneCategory($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $category = $this->categoriesRepository->findOneBy(['id' => $id]);
        
        $data = [
            'id' => $category->getId(),
            'name' => $category->getName(),
            'notes' => $category->getNotes(),
            'user' => $category->getUser()->getId()
        ];

        return new JsonResponse($data, Response::HTTP_OK);
    }

    /**
     * @Route("/update/{id}", name="update_category", methods={"PATCH"})
     */
    public function updateCategory($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $entityManager = $this->getDoctrine()->getManager();
        $category = $entityManager->getRepository(Categories::class)->find($id);
        //$category = $this->categoriesRepository->findOneBy(['id' => $id]);
        
  
        
        $category->setName($data['name']);
        $category->setNotes($data['notes']);

        $entityManager->flush();

        return new JsonResponse($category->getId(), Response::HTTP_OK);
    }

    

    /**
     * @Route("/delete/{id}", name="delete_category", methods={"DELETE"})
     */
    public function deleteCategory($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $entityManager = $this->getDoctrine()->getManager();
        $category = $entityManager->getRepository(Categories::class)->find($id);
  
        $entityManager->remove($category);
        $entityManager->flush();

        return new JsonResponse('deleted', Response::HTTP_OK);
    }

    /**
     * @Route("/user/{id}", name="get_user_categories", methods={"GET"})
     */
    public function getUserCategories($id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $user = $this->jwtService->getUserFromRequest($request);
        if ($user === null) {
            return new JsonResponse(null, Response::HTTP_UNAUTHORIZED);
        }
        $userId = $user->getId();
        if($userId != $id) {
            return new JsonResponse(null, Response::HTTP_OK);
        }

        $categories = $this->categoriesRepository->findBy(['user' => $id]);
        
        $data = [];
        foreach ($categories as $category) {
            $data[] = [
                'id' => $category->getId(),
                'name' => $category->getName(),
                'notes' => $category->getNotes(),
                'user' => $category->getUser()->getusername()
            ];
        }

        return new JsonResponse($data, Response::HTTP_OK);
    }

}
