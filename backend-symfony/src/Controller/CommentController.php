<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Repository\CommentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/comments', name: 'api_comments_')]
class CommentController extends AbstractController
{
    // Récupérer la liste des commentaires
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(CommentRepository $commentRepository): JsonResponse
    {
        $comments = $commentRepository->findBy([], ['createdAt' => 'DESC']);

        $data = array_map(function (Comment $comment) {
            return [
                'id' => (string) $comment->getId(),
                'author' => $comment->getAuthor(),
                'avatar' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=' . urlencode($comment->getAuthor()),
                'content' => $comment->getContent(),
                'likes' => $comment->getLikes() ?? 0,
                'date' => $comment->getCreatedAt()->format('d/m/Y à H:i')
            ];
        }, $comments);

        return $this->json($data);
    }

    // Ajouter un nouveau commentaire
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (empty($payload['content'])) {
            return $this->json(['error' => 'Le contenu ne peut pas être vide.'], 400);
        }

        $comment = new Comment();
        $comment->setAuthor($payload['author'] ?? 'Visiteur');
        $comment->setContent($payload['content']);
        $comment->setCreatedAt(new \DateTimeImmutable());
        $comment->setLikes(0);

        $em->persist($comment);
        $em->flush();

        return $this->json(['status' => 'Commentaire créé avec succès !', 'id' => $comment->getId()], 201);
    }
}
