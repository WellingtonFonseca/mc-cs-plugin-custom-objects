<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\CustomObject;

use Mautic\CoreBundle\Controller\CommonController;
use Mautic\CoreBundle\Form\Type\DateRangeType;
use Mautic\CoreBundle\Model\AuditLogModel;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectVersionManager;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionImportAlerts;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectRouteProvider;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Response;

class ViewController extends CommonController
{
    public function viewAction(
        FormFactoryInterface $formFactory,
        CustomObjectModel $customObjectModel,
        AuditLogModel $auditLogModel,
        CustomObjectPermissionProvider $permissionProvider,
        CustomObjectRouteProvider $routeProvider,
        CustomObjectVersionManager $versionManager,
        int $objectId
    ): Response {
        $request = $this->getCurrentRequest();

        try {
            $customObject = $customObjectModel->fetchEntity($objectId);
            $permissionProvider->canView($customObject);
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        $route         = $routeProvider->buildViewRoute($objectId);
        $dateRangeForm = $formFactory->create(
            DateRangeType::class,
            $request->get('daterange', []),
            ['action' => $route]
        );
        $stats = $customObjectModel->getItemsLineChartData(
            new \DateTime($dateRangeForm->get('date_from')->getData()),
            new \DateTime($dateRangeForm->get('date_to')->getData()),
            $customObject
        );

        $auditLogs = $auditLogModel->getLogForObject(
            'customObject',
            $objectId,
            $customObject->getDateAdded(),
            10,
            'customObjects'
        );

        return $this->delegateView(
            [
                'returnUrl'      => $route,
                'viewParameters' => [
                    'customObject'  => $customObject,
                    'dateRangeForm' => $dateRangeForm->createView(),
                    'stats'         => $stats,
                    'logs'          => $auditLogs,
                    'history'      => $versionManager->history($customObject),
                    // what an import of a definition just did to this object, shown once above the details
                    'importAlerts'  => $request->getSession()->getFlashBag()->get(CustomObjectDefinitionImportAlerts::SESSION_KEY),
                ],
                'contentTemplate' => '@CustomObjects/CustomObject/detail.html.twig',
                'passthroughVars' => [
                    'mauticContent' => 'customObject',
                    'activeLink'    => "#mautic_custom_object_{$objectId}",
                    'route'         => $route,
                ],
            ]
        );
    }

    /**
     * GET /s/custom/object/details/{objectId}: the body of the modal opened by a click on an object's name in the list:
     * its fields (label, alias, type, required, unique, default value, options), nothing else. Same access rule as the
     * object page. The footer has Editar (only for who may edit the object), Detalhes (the object page) and Fechar.
     */
    public function detailsAction(
        CustomObjectModel $customObjectModel,
        CustomObjectPermissionProvider $permissionProvider,
        CustomObjectVersionManager $versionManager,
        int $objectId
    ): Response {
        try {
            $customObject = $customObjectModel->fetchEntity($objectId);
            $permissionProvider->canView($customObject);
        } catch (NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ForbiddenException $e) {
            return $this->accessDenied(false, $e->getMessage());
        }

        // Editar in the footer only for who may edit this object (same rule as the edit page)
        try {
            $permissionProvider->canEdit($customObject);
            $canEdit = true;
        } catch (ForbiddenException) {
            $canEdit = false;
        }

        return $this->delegateView([
            'viewParameters'  => ['customObject' => $customObject, 'canEdit' => $canEdit, 'history' => $versionManager->history($customObject)],
            'contentTemplate' => '@CustomObjects/CustomObject/details_modal.html.twig',
            'passthroughVars' => ['route' => false],
        ]);
    }
}
