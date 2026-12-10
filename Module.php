<?php

namespace Matomo;

use Omeka\Module\AbstractModule;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\EventManager\Event;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\View\Renderer\PhpRenderer;
use Matomo\Form\SettingsForm;

class Module extends AbstractModule
{
    public function getConfigForm(PhpRenderer $renderer)
    {
        $serviceLocator = $this->getServiceLocator();
        $formElementManager = $serviceLocator->get('FormElementManager');
        $settings = $serviceLocator->get('Omeka\Settings');
        $form = $formElementManager->get(SettingsForm::class);

        $data = [];
        foreach ($form as $element) {
            $name = $element->getName();
            if (null !== ($value = $settings->get($name))) {
                $data[$name] = $value;
            }
        }
        $form->setData($data);

        return $renderer->partial('matomo/config-form', ['form' => $form]);
    }

    public function handleConfigForm(AbstractController $controller)
    {
        $serviceLocator = $this->getServiceLocator();
        $formElementManager = $serviceLocator->get('FormElementManager');
        $settings = $serviceLocator->get('Omeka\Settings');
        $form = $formElementManager->get(SettingsForm::class);

        $form->setData($controller->params()->fromPost());
        if (!$form->isValid()) {
            $controller->messenger()->addFormErrors($form);
            return false;
        }

        $formData = $form->getData();
        foreach ($form as $element) {
            $name = $element->getName();
            if (str_starts_with($name, 'matomo_') && isset($formData[$name])) {
                $settings->set($name, $formData[$name]);
            }
        }

        return true;
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
        $sharedEventManager->attach('*', 'view.layout', [$this, 'onViewLayout']);
        $sharedEventManager->attach(
            'Omeka\Form\SiteSettingsForm',
            'form.add_elements',
            [$this, 'onSiteSettingsFormAddElements'],
        );
        $sharedEventManager->attach(
            'Omeka\Form\SiteSettingsForm',
            'form.add_input_filters',
            [$this, 'onSiteSettingsFormAddInputFilters'],
        );
    }

    public function onViewLayout(Event $event)
    {
        $serviceLocator = $this->getServiceLocator();
        $settings = $serviceLocator->get('Omeka\Settings');

        $view = $event->getTarget();

        // If admin tracking is disabled and we are on an admin page, do nothing
        $track_admin = $settings->get('matomo_track_admin', false);
        if (!$track_admin) {
            $isAdmin = $view->params()->fromRoute('__ADMIN__', false);
            if ($isAdmin) {
                return;
            }
        }

        $isSite = $view->params()->fromRoute('__SITE__', false);
        if ($isSite) {
            $siteSettings = $serviceLocator->get('Omeka\Settings\Site');
            $js_tracking_code = trim($siteSettings->get('matomo_js_tracking_code', ''));
            if (!$js_tracking_code) {
                $js_tracking_code = trim($settings->get('matomo_js_tracking_code', ''));
            }
        } else {
            $js_tracking_code = trim($settings->get('matomo_js_tracking_code', ''));
        }

        if (!$js_tracking_code) {
            $js_tracking_code = trim($view->partial('matomo/js-tracking-code'));
        }

        // Do nothing if the module is not configured
        if (!$js_tracking_code) {
            return;
        }

        $js_tracking_code = strip_tags($js_tracking_code);

        $view->headScript()->appendScript($js_tracking_code);
    }

    public function onSiteSettingsFormAddElements(Event $event)
    {
        $form = $event->getTarget();
        $settings = $form->getSiteSettings();

        $elementGroups = $form->getOption('element_groups');
        $elementGroups['matomo'] = 'Matomo';
        $form->setOption('element_groups', $elementGroups);

        $form->add([
            'name' => 'matomo_url',
            'type' => 'Laminas\Form\Element\Text',
            'options' => [
                'element_group' => 'matomo',
                'label' => 'Matomo URL', // @translate
                'info' => 'Overrides global parameter', // @translate
            ],
            'attributes' => [
                'placeholder' => 'https://matomo.example.com/',
                'value' => $settings->get('matomo_url'),
            ],
        ]);

        $form->add([
            'name' => 'matomo_site_id',
            'type' => 'Laminas\Form\Element\Text',
            'options' => [
                'element_group' => 'matomo',
                'label' => 'Matomo Site ID', // @translate
                'info' => 'Overrides global parameter', // @translate
            ],
            'attributes' => [
                'value' => $settings->get('matomo_site_id'),
            ],
        ]);

        $form->add([
            'name' => 'matomo_js_tracking_code',
            'type' => 'Laminas\Form\Element\Textarea',
            'options' => [
                'element_group' => 'matomo',
                'label' => 'Javascript tracking code', // @translate
                'info' => 'Copy here the Javascript code given by Matomo. HTML tags will be automatically stripped. If set, parameters "Matomo URL" and "Matomo Site ID" are ignored. Overrides global parameter',  // @translate
            ],
            'attributes' => [
                'rows' => 10,
                'value' => $settings->get('matomo_js_tracking_code'),
            ],
        ]);
    }

    public function onSiteSettingsFormAddInputFilters(Event $event)
    {
        $inputFilter = $event->getParam('inputFilter');

        $inputFilter->add([
            'name' => 'matomo_js_tracking_code',
            'allow_empty' => true,
            'filters' => [
                ['name' => 'Laminas\Filter\StripTags'],
            ],
        ]);

        $event->setParam('inputFilter', $inputFilter);
    }

    public function getConfig()
    {
        return require __DIR__ . '/config/module.config.php';
    }
}
