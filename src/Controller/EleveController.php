<?php

namespace App\Controller;

use Symfony\Component\Form\Flow\DataStorage\SessionDataStorage;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Entity\Eleve;
use App\Form\EleveType;
use App\Repository\EleveRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Form\Eleve\EleveFlowType;
use Symfony\Component\Form\Flow\DataStorage\NullDataStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Entity\AssuranceScolaire;
use Symfony\Component\Form\FormError;
use App\Entity\Medecin;
use App\Entity\SecuriteSocial;
use App\Entity\LesParent;
use App\Entity\Statut;
#[Route('/eleve')]
final class EleveController extends AbstractController
{
    #[Route(name: 'app_eleve_index', methods: ['GET'])]
    public function index(EleveRepository $eleveRepository): Response
    {
        return $this->render('eleve/index.html.twig', [
            'eleves' => $eleveRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_eleve_new', methods: ['GET'])]
    public function new(EntityManagerInterface $em): Response
    {
        $eleve = new Eleve();
        $em->persist($eleve);
        $em->flush();

        return $this->redirectToRoute('app_eleve_edit', ['id' => $eleve->getId()]);
    }

    #[Route('/{id}', name: 'app_eleve_show', methods: ['GET'])]
    public function show(Eleve $eleve): Response
    {
        return $this->render('eleve/show.html.twig', [
            'eleve' => $eleve,
        ]);
    }

#[Route('/{id}/edit', name: 'app_eleve_edit', methods: ['GET', 'POST'])]
public function edit(Request $request, Eleve $eleve, EntityManagerInterface $em): Response
{
    return $this->handleFlow($request, $em, $eleve);
}


    #[Route('/{id}', name: 'app_eleve_delete', methods: ['POST'])]
    public function delete(Request $request, Eleve $eleve, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$eleve->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($eleve);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_eleve_index', [], Response::HTTP_SEE_OTHER);
    }
    private function handleFlow(Request $request, EntityManagerInterface $em, Eleve $eleve): Response
{
    // 1. Choix lus directement dans la requête (une seule fois chacun)
    $scolariteEnvoyee = $this->applyAssurance($request, $em, $eleve);
    $santeEnvoyee = $this->applyMedecin($request, $em, $eleve);
    $this->applySecu($request, $em, $eleve);
    $parentsResult = $this->applyParents($request, $em, $eleve);

    // 2. Création du flow, et UN SEUL handleRequest
    $flow = $this->createForm(EleveFlowType::class, $eleve, [
        'data_storage' => new NullDataStorage(),
    ]);
    $flow->handleRequest($request);

    // 3. Toutes les erreurs, AVANT de tester la validité
    if ($flow->isSubmitted()) {
        if ($scolariteEnvoyee && !$eleve->getAssuranceScolaire()) {
            $flow->addError(new FormError('Choisissez une assurance ou ajoutez-en une (nom obligatoire, 50 caractères maximum).'));
        }
        if ($santeEnvoyee && !$eleve->getMedecinEleve()) {
            $flow->addError(new FormError('Choisissez un médecin ou ajoutez-en un (nom, prénom, adresse et téléphone à 10 chiffres obligatoires).'));
        }
        if ($santeEnvoyee && !$eleve->getSecuEleve()) {
            $flow->addError(new FormError('Choisissez un centre de sécurité sociale ou ajoutez-en un (nom et adresse obligatoires).'));
        }
        if ($parentsResult['sent']) {
            if ($parentsResult['error']) {
                $flow->addError(new FormError($parentsResult['error']));
            } elseif ($eleve->getParentEleve()->isEmpty()) {
                $flow->addError(new FormError('Ajoutez au moins un parent.'));
            }
        }
    }

    $valide = $flow->isSubmitted() && $flow->isValid();

    // 4. Photos (élève et MDL)
    if ($valide) {
        $this->savePhotos($eleve);
    }

    // 5. Dernière étape terminée : on publie
    if ($valide && $flow->isFinished()) {
        $eleve->setStatus('published');
        $em->flush();

        return $this->redirectToRoute('app_eleve_show', ['id' => $eleve->getId()], Response::HTTP_SEE_OTHER);
    }

    $status = match (true) {
        !$flow->isSubmitted() => Response::HTTP_OK,
        !$flow->isValid()     => Response::HTTP_UNPROCESSABLE_ENTITY,
        default               => Response::HTTP_SEE_OTHER,
    };

    // 6. Un seul appel : il fait avancer currentStep sur l'entité
    $stepForm = $flow->getStepForm();

    // 7. Étape validée mais pas terminée : on enregistre données ET nouvelle étape
    if ($valide) {
        $em->flush();
    }

    return $this->render('eleve/flow.html.twig', [
        'form' => $stepForm,
        'eleve' => $eleve,
    ], new Response(status: $status));
}
private function savePhoto(Eleve $eleve): void
{
    $file = $eleve->getPhotoFile();
    if (!$file) {
        return;   // aucune nouvelle photo : on garde l'ancienne
    }

    $dir = $this->getParameter('kernel.project_dir').'/public/uploads/photos';
    $name = bin2hex(random_bytes(8)).'.'.$file->guessExtension();

    $file->move($dir, $name);
    $eleve->setPhoto($name);
    $eleve->setPhotoFile(null);
}
/**
 * Applique le choix d'assurance de l'étape "scolarite".
 * Retourne true si cette étape vient d'être envoyée.
 */
private function applyAssurance(Request $request, EntityManagerInterface $em, Eleve $eleve): bool
{
    if (!$request->isMethod('POST')) {
        return false;
    }

    $data = $request->request->all('eleve_flow')['scolarite'] ?? null;
    if (!is_array($data)) {
        return false;
    }

    if (!empty($data['ajouterAssurance'])) {
        $nom = trim((string) ($data['nouvelleAssuranceNom'] ?? ''));
        $adresse = trim((string) ($data['nouvelleAssuranceAdresse'] ?? ''));

        // vide ou trop long (limite VARCHAR(50)) : rien n'est enregistré, l'erreur sera affichée
        if ($nom === '' || mb_strlen($nom) > 50 || mb_strlen($adresse) > 50) {
            $eleve->setAssuranceScolaire(null);

            return true;
        }

        $assurance = $em->getRepository(AssuranceScolaire::class)
            ->findOneBy(['Nom' => $nom, 'Adresse' => $adresse]);

        if (!$assurance) {
            $assurance = (new AssuranceScolaire())->setNom($nom)->setAdresse($adresse);
            $em->persist($assurance);
        }

        $eleve->setAssuranceScolaire($assurance);
    } elseif (!empty($data['AssuranceScolaire'])) {
        $eleve->setAssuranceScolaire(
            $em->getRepository(AssuranceScolaire::class)->find((int) $data['AssuranceScolaire'])
        );
    } else {
        $eleve->setAssuranceScolaire(null);
    }

    return true;
}
/**
 * Applique le choix de médecin de l'étape "sante".
 * Retourne true si cette étape vient d'être envoyée.
 */
private function applyMedecin(Request $request, EntityManagerInterface $em, Eleve $eleve): bool
{
    if (!$request->isMethod('POST')) {
        return false;
    }

    $data = $request->request->all('eleve_flow')['sante'] ?? null;
    if (!is_array($data)) {
        return false;
    }

    if (!empty($data['ajouterMedecin'])) {
        $nom = trim((string) ($data['nouveauMedecinNom'] ?? ''));
        $prenom = trim((string) ($data['nouveauMedecinPrenom'] ?? ''));
        $adresse = trim((string) ($data['nouveauMedecinAdresse'] ?? ''));
        $tel = preg_replace('/[\s.\-]/', '', (string) ($data['nouveauMedecinTel'] ?? ''));

        $valide = $nom !== '' && $prenom !== '' && $adresse !== ''
            && mb_strlen($nom) <= 255 && mb_strlen($prenom) <= 255 && mb_strlen($adresse) <= 255
            && preg_match('/^0\d{9}$/', $tel);

        if (!$valide) {
            $eleve->setMedecinEleve(null);   // l'erreur sera affichée par handleFlow

            return true;
        }

        $telInt = (int) $tel;   // la colonne Tel est un entier : le 0 initial n'est pas conservé

        $medecin = $em->getRepository(Medecin::class)->findOneBy([
            'Nom' => $nom,
            'Prenom' => $prenom,
            'Adresse' => $adresse,
            'Tel' => $telInt,
        ]);

        if (!$medecin) {
            $medecin = (new Medecin())
                ->setNom($nom)
                ->setPrenom($prenom)
                ->setAdresse($adresse)
                ->setTel($telInt);
            $em->persist($medecin);
        }

        $eleve->setMedecinEleve($medecin);
    } elseif (!empty($data['medecin_eleve'])) {
        $eleve->setMedecinEleve(
            $em->getRepository(Medecin::class)->find((int) $data['medecin_eleve'])
        );
    } else {
        $eleve->setMedecinEleve(null);
    }

    return true;
}
private function moveUpload(UploadedFile $file, string $subDir): string
{
    $dir = $this->getParameter('kernel.project_dir').'/public/uploads/'.$subDir;
    $name = bin2hex(random_bytes(8)).'.'.$file->guessExtension();

    $file->move($dir, $name);

    return $name;
}

private function savePhotos(Eleve $eleve): void
{
    // photo de l'élève
    if ($file = $eleve->getPhotoFile()) {
        $eleve->setPhoto($this->moveUpload($file, 'photos'));
        $eleve->setPhotoFile(null);
    }

    // photo MDL
    $mdl = $eleve->getMdlEleve();
    if ($mdl && ($file = $mdl->getPhotoFile())) {
        $mdl->setPhoto($this->moveUpload($file, 'mdl'));
        $mdl->setPhotoFile(null);
    }
}
/**
 * Applique le choix du centre de sécurité sociale de l'étape "sante".
 * Retourne true si cette étape vient d'être envoyée.
 */
private function applySecu(Request $request, EntityManagerInterface $em, Eleve $eleve): bool
{
    if (!$request->isMethod('POST')) {
        return false;
    }

    $data = $request->request->all('eleve_flow')['sante'] ?? null;
    if (!is_array($data)) {
        return false;
    }

    if (!empty($data['ajouterSecu'])) {
        $nom = trim((string) ($data['nouvelleSecuNom'] ?? ''));
        $adresse = trim((string) ($data['nouvelleSecuAdresse'] ?? ''));

        // limite 255 : à adapter si votre colonne est plus courte
        if ($nom === '' || $adresse === '' || mb_strlen($nom) > 255 || mb_strlen($adresse) > 255) {
            $eleve->setSecuEleve(null);   // l'erreur sera affichée par handleFlow

            return true;
        }

        $secu = $em->getRepository(SecuriteSocial::class)
            ->findOneBy(['Nom' => $nom, 'Adresse' => $adresse]);

        if (!$secu) {
            $secu = (new SecuriteSocial())->setNom($nom)->setAdresse($adresse);
            $em->persist($secu);
        }

        $eleve->setSecuEleve($secu);
    } elseif (!empty($data['secu_eleve'])) {
        $eleve->setSecuEleve(
            $em->getRepository(SecuriteSocial::class)->find((int) $data['secu_eleve'])
        );
    } else {
        $eleve->setSecuEleve(null);
    }

    return true;
}
/**
 * Applique le choix des parents de l'étape "parents".
 *
 * @return array{sent: bool, error: ?string}
 */
private function applyParents(Request $request, EntityManagerInterface $em, Eleve $eleve): array
{
    if (!$request->isMethod('POST')) {
        return ['sent' => false, 'error' => null];
    }

    $data = $request->request->all('eleve_flow')['parents'] ?? null;
    if (!is_array($data)) {
        return ['sent' => false, 'error' => null];
    }

    $error = null;

    foreach ((array) ($data['nouveauxParents'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }

        $nom = trim((string) ($row['Nom'] ?? ''));
        $prenom = trim((string) ($row['Prenom'] ?? ''));
        $adresse = trim((string) ($row['Adresse'] ?? ''));
        $portable = preg_replace('/[\s.\-]/', '', (string) ($row['Tel_portable'] ?? ''));
        $fixe = preg_replace('/[\s.\-]/', '', (string) ($row['Tel_fixe'] ?? ''));
        $entreprise = preg_replace('/[\s.\-]/', '', (string) ($row['Tel_entreprise'] ?? ''));
        $poste = trim((string) ($row['Poste'] ?? ''));
        $statutId = (int) ($row['Statut_parent'] ?? 0);

        // ligne entièrement vide : ignorée
        if ($nom === '' && $prenom === '' && $adresse === '' && $portable === '') {
            continue;
        }

        $statut = $statutId ? $em->getRepository(Statut::class)->find($statutId) : null;

        $valide = $nom !== '' && $prenom !== '' && $adresse !== ''
            && preg_match('/^0\d{9}$/', $portable)
            && ($fixe === '' || preg_match('/^0\d{9}$/', $fixe))
            && ($entreprise === '' || preg_match('/^0\d{9}$/', $entreprise))
            && $statut !== null;

        if (!$valide) {
            $error = 'Pour chaque nouveau parent : nom, prénom, adresse, statut et téléphone portable (10 chiffres commençant par 0) sont obligatoires.';

            continue;
        }

        // on ne réutilise un parent que s'il est déjà celui de cet élève
        $existe = false;
        foreach ($eleve->getParentEleve() as $existant) {
            if ($existant->getNom() === $nom && $existant->getPrenom() === $prenom) {
                $existe = true;
                break;
            }
        }
        if ($existe) {
            continue;
        }

        $parent = (new LesParent())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setAdresse($adresse)
            ->setTelPortable((int) $portable)
            ->setTelFixe($fixe !== '' ? (int) $fixe : null)
            ->setTelEntreprise($entreprise !== '' ? (int) $entreprise : null)
            ->setPoste($poste !== '' ? $poste : null)
            ->setStatutParent($statut);

        $em->persist($parent);
        $eleve->addParentEleve($parent);
    }

    return ['sent' => true, 'error' => $error];
}
}
