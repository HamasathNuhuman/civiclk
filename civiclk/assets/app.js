(function () {
    'use strict';

    const data = window.serviceRequirements;
    const services = data.Services || [];
    const subcategories = data.Subcategories || [];
    const documents = data.Documents || [];
    const rules = data['Eligibility Rules'] || [];
    const questions = data.Questions || [];
    const missingGuidance = data['Missing Guidance'] || [];
    const serviceList = document.getElementById('service-list');
    const serviceHeading = document.getElementById('service-heading');
    const serviceBody = document.getElementById('service-body');
    const searchInput = document.getElementById('service-search');
    const heroVideo = document.getElementById('hero-video');
    const motionToggle = document.getElementById('motion-toggle');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    // Translation helper function
    function t(key) {
        if (window.languageManager && window.languageManager.translations) {
            const lang = window.languageManager.currentLanguage;
            const trans = window.languageManager.translations[lang];
            if (trans && trans.service && trans.service[key]) {
                return trans.service[key];
            }
        }
        // Fallback - return the English default
        const en = window.languageManager && window.languageManager.translations && window.languageManager.translations.en;
        if (en && en.service && en.service[key]) {
            return en.service[key];
        }
        return key;
    }

    function setupLanguageChangeListener() {
        window.addEventListener('language-changed', render);
    }

    function updateMotionControl() {
        motionToggle.textContent = heroVideo.paused ? 'Play background video ▶' : 'Pause background video Ⅱ';
    }

    function playHeroVideo() {
        if (!heroVideo.getAttribute('src')) heroVideo.src = heroVideo.dataset.src;
        heroVideo.play().catch(updateMotionControl);
    }

    motionToggle.hidden = false;
    heroVideo.addEventListener('play', updateMotionControl);
    heroVideo.addEventListener('pause', updateMotionControl);
    heroVideo.addEventListener('error', () => {
        motionToggle.hidden = true;
    });
    motionToggle.addEventListener('click', () => {
        if (heroVideo.paused) playHeroVideo();
        else heroVideo.pause();
    });
    reducedMotion.addEventListener('change', (event) => {
        if (event.matches) heroVideo.pause();
    });
    if (!reducedMotion.matches && !(navigator.connection && navigator.connection.saveData)) {
        playHeroVideo();
    }

    let activeServiceId = services[0] ? services[0].service_id : '';
    let activeSubcategory = null;
    let activeTab = 'overview';
    let searchQuery = '';

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    function serviceIcon(serviceId, className) {
        const icons = {
            DL: 'M5 16h14l-1.3-5.2a2 2 0 0 0-1.9-1.5H8.2a2 2 0 0 0-1.9 1.5L5 16Zm0 0v2m14-2v2M7 16h.01M17 16h.01M8 9.3l1-3h6l1 3',
            NIC: 'M4 6h16v12H4z M7 10a2 2 0 1 0 4 0 2 2 0 0 0-4 0Zm-1 5c.5-2 5.5-2 6 0M14 10h3M14 13h3',
            PP: 'M6 3h12v18H6z M6 6h12 M9 13a3 3 0 1 0 6 0 3 3 0 0 0-6 0Zm3-3v6m-3-3h6',
            BC: 'M7 3h7l4 4v14H7z M14 3v4h4 M12.5 10v6m-3-3h6',
            DC: 'M7 3h7l4 4v14H7z M14 3v4h4 M10 12h5m-5 3h5m-5 3h3',
            EDU: 'M3 9l9-4 9 4-9 4-9-4Zm4 2v4c3 2 7 2 10 0v-4m4-2v6'
        };
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.6');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', className);
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', icons[serviceId] || icons.DC);
        svg.append(path);
        return svg;
    }

    function rowsFor(collection, field, id) {
        return collection.filter((item) => item[field] === id);
    }

    function currentService() {
        return services.find((service) => service.service_id === activeServiceId);
    }

    function safeLink(url, label, className) {
        if (!url || !/^https:\/\/[^\s]+$/i.test(url)) return null;
        const link = element('a', className || 'source-link', label);
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        return link;
    }

    function statusBadge(status) {
        const text = status || 'Check with department';
        const badge = element('span', 'status-badge', text);
        if (/needs|confirm|case-specific/i.test(text)) badge.classList.add('status-caution');
        else if (/official/i.test(text)) badge.classList.add('status-official');
        return badge;
    }

    function renderServiceNavigation() {
        serviceList.replaceChildren();
        services.forEach((service) => {
            const count = rowsFor(subcategories, 'service_id', service.service_id).length;
            const button = element('button', 'service-nav-item');
            button.type = 'button';
            button.setAttribute('aria-current', service.service_id === activeServiceId ? 'page' : 'false');
            const icon = element('span', 'service-nav-icon');
            icon.append(serviceIcon(service.service_id, 'service-icon'));
            const text = element('span', 'nav-text');
            text.append(
                element('span', 'nav-title', service.service_name),
                element('span', 'nav-count', `${count} ${t('nav_pathways')}`)
            );
            const arrow = element('span', 'nav-arrow', '↗');
            arrow.setAttribute('aria-hidden', 'true');
            button.append(icon, text, arrow);
            button.addEventListener('click', () => {
                activeServiceId = service.service_id;
                activeSubcategory = null;
                render();
            });
            serviceList.append(button);
        });
    }

    function renderServiceHeader() {
        const service = currentService();
        serviceHeading.replaceChildren();
        if (!service) return;

        const mark = element('span', 'service-heading-icon');
        mark.append(serviceIcon(service.service_id, 'service-icon'));
        const headingText = element('div', 'service-heading-copy');
        headingText.append(
            element('p', 'department-name', service.responsible_department),
            element('h3', '', service.service_name)
        );
        headingText.append(element('p', 'service-description', service.description));
        const officialLink = safeLink(service.official_homepage_url, `${t('official_website')} ↗`, 'official-link');
        if (officialLink) headingText.append(officialLink);
        serviceHeading.append(mark, headingText);
    }

    function matchesSearch(subcategory) {
        if (!searchQuery) return true;
        const relatedDocs = rowsFor(documents, 'subcategory_id', subcategory.subcategory_id);
        const relatedRules = rowsFor(rules, 'subcategory_id', subcategory.subcategory_id);
        const relatedQuestions = rowsFor(questions, 'subcategory_id', subcategory.subcategory_id);
        const relatedGuidance = rowsFor(missingGuidance, 'subcategory_id', subcategory.subcategory_id);
        const searchable = [
            subcategory.subcategory_name,
            subcategory.description,
            subcategory.eligibility_summary,
            ...relatedDocs.flatMap((item) => [item.document_name, item.instructions_and_conditions]),
            ...relatedRules.flatMap((item) => [item.rule_name, item.condition_logic, item.positive_outcome]),
            ...relatedQuestions.map((item) => item.question_text),
            ...relatedGuidance.flatMap((item) => [item.missing_item_or_scenario, item.customer_guidance])
        ].join(' ').toLocaleLowerCase();
        return searchable.includes(searchQuery);
    }

    function renderPathwayList() {
        const paths = rowsFor(subcategories, 'service_id', activeServiceId).filter(matchesSearch);
        const wrapper = element('div', 'pathway-view');
        const intro = element('div', 'pathway-intro');
        const pluralKey = paths.length === 1 ? 'pathways_count_single' : 'pathways_count_plural';
        const resultCount = searchQuery
            ? `${paths.length} ${paths.length === 1 ? t('result') : t('results')}`
            : `${paths.length} ${t(pluralKey)}`;
        intro.append(
            element('p', 'eyebrow', t('choose_pathway')),
            element('span', 'result-count', resultCount)
        );
        wrapper.append(intro);

        if (paths.length === 0) {
            const empty = element('div', 'empty-state');
            empty.append(
                element('span', 'empty-icon', '⌕'),
                element('h4', '', t('no_matching')),
                element('p', '', t('try_search'))
            );
            wrapper.append(empty);
        } else {
            const grid = element('div', 'pathway-grid');
            paths.forEach((path, index) => {
                const card = element('button', 'pathway-card');
                card.type = 'button';
                card.setAttribute('aria-label', `View ${path.subcategory_name} requirements`);
                const top = element('span', 'pathway-card-top');
                top.append(
                    element('span', 'pathway-number', String(index + 1).padStart(2, '0')),
                    element('span', 'pathway-arrow', '↗')
                );
                const cardStatus = statusBadge(path.verification_status);
                card.append(
                    top,
                    element('span', 'pathway-title', path.subcategory_name),
                    element('span', 'pathway-description', path.description),
                    cardStatus
                );
                card.addEventListener('click', () => {
                    activeSubcategory = path;
                    activeTab = 'overview';
                    searchInput.value = '';
                    searchQuery = '';
                    render();
                });
                grid.append(card);
            });
            wrapper.append(grid);
        }
        serviceBody.replaceChildren(wrapper);
    }

    function renderTabBar() {
        const tabs = [
            ['overview', t('overview')],
            ['documents', t('documents')],
            ['eligibility', t('eligibility')],
            ['guidance', t('guidance')]
        ];
        const bar = element('div', 'detail-tabs');
        bar.setAttribute('role', 'tablist');
        tabs.forEach(([id, label]) => {
            const button = element('button', 'detail-tab', label);
            button.type = 'button';
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', id === activeTab ? 'true' : 'false');
            button.addEventListener('click', () => {
                activeTab = id;
                renderDetail();
            });
            bar.append(button);
        });
        return bar;
    }

    function addPanelTitle(panel, eyebrow, title, description) {
        const heading = element('div', 'panel-heading');
        heading.append(
            element('p', 'eyebrow', eyebrow),
            element('h4', '', title)
        );
        if (description) heading.append(element('p', 'panel-description', description));
        panel.append(heading);
    }

    function renderOverview(path) {
        const panel = element('div', 'detail-panel');
        addPanelTitle(panel, t('at_glance'), t('your_pathway'), path.description);

        const summary = element('div', 'summary-card');
        summary.append(
            element('span', 'summary-label', t('eligibility_summary')),
            element('p', '', path.eligibility_summary || t('check_dept'))
        );
        panel.append(summary);

        const docCount = rowsFor(documents, 'subcategory_id', path.subcategory_id).length;
        const ruleCount = rowsFor(rules, 'subcategory_id', path.subcategory_id).length;
        const factGrid = element('div', 'fact-grid');
        [
            [t('documents_listed'), String(docCount)],
            [t('eligibility_checks'), String(ruleCount)],
            [t('information_status'), path.verification_status || t('confirm_dept')]
        ].forEach(([label, value]) => {
            const fact = element('div', 'fact-card');
            fact.append(element('span', 'fact-label', label), element('strong', 'fact-value', value));
            factGrid.append(fact);
        });
        panel.append(factGrid);

        const notice = element('div', 'notice-card');
        notice.append(
            element('span', 'notice-icon', '!'),
            element('p', '', t('preparation_guide'))
        );
        panel.append(notice);

        const source = safeLink(path.source_url, `${t('open_source')} ↗`, 'source-link prominent-source');
        if (source) panel.append(source);
        return panel;
    }

    function renderDocuments(path) {
        const panel = element('div', 'detail-panel');
        const items = rowsFor(documents, 'subcategory_id', path.subcategory_id);
        addPanelTitle(panel, t('prepare_papers'), t('documents_to_know'), `${items.length} ${t('items_listed')}`);
        if (items.length === 0) {
            panel.append(element('p', 'empty-inline', t('no_documents')));
            return panel;
        }
        const list = element('div', 'record-list');
        items.forEach((item) => {
            const card = element('article', 'record-card');
            const header = element('div', 'record-header');
            header.append(element('h5', '', item.document_name), statusBadge(item.mandatory_status));
            card.append(header);
            if (item.applies_when) card.append(element('p', 'record-applies', `${t('applies')}${item.applies_when}`));
            if (item.instructions_and_conditions) card.append(element('p', 'record-copy', item.instructions_and_conditions));
            if (item.verification_status) card.append(statusBadge(item.verification_status));
            const source = safeLink(item.source_url, `${t('source')} ↗`, 'record-source');
            if (source) card.append(source);
            list.append(card);
        });
        panel.append(list);
        return panel;
    }

    function renderEligibility(path) {
        const panel = element('div', 'detail-panel');
        const pathRules = rowsFor(rules, 'subcategory_id', path.subcategory_id);
        addPanelTitle(panel, t('check_details'), t('eligibility'), t('screening_points'));

        const summary = element('div', 'summary-card');
        summary.append(
            element('span', 'summary-label', t('eligibility_summary')),
            element('p', '', path.eligibility_summary || t('check_dept'))
        );
        panel.append(summary);
        const pathSource = safeLink(path.source_url, `${t('open_source')} ↗`, 'source-link prominent-source');
        if (pathSource) panel.append(pathSource);

        if (pathRules.length) {
            panel.append(element('h5', 'subsection-title', t('eligibility_rules')));
            const list = element('div', 'record-list');
            pathRules.forEach((item) => {
                const card = element('article', 'record-card rule-card');
                card.append(
                    element('h5', '', item.rule_name),
                    element('p', 'rule-condition', item.condition_logic),
                    element('p', 'record-copy', item.positive_outcome)
                );
                if (item.limitations_or_follow_up) card.append(element('p', 'record-followup', item.limitations_or_follow_up));
                card.append(statusBadge(item.verification_status));
                const source = safeLink(item.source_url, `${t('source')} ↗`, 'record-source');
                if (source) card.append(source);
                list.append(card);
            });
            panel.append(list);
        }

        if (!pathRules.length) {
            panel.append(element('p', 'empty-inline', t('no_eligibility')));
        }
        return panel;
    }

    function renderMissingGuidance(path) {
        const panel = element('div', 'detail-panel');
        const items = rowsFor(missingGuidance, 'subcategory_id', path.subcategory_id);
        addPanelTitle(panel, t('when_snag'), t('if_missing'), t('next_steps'));
        if (items.length === 0) {
            panel.append(element('p', 'empty-inline', t('no_guidance')));
            return panel;
        }
        const list = element('div', 'record-list');
        items.forEach((item) => {
            const card = element('article', 'record-card guidance-card');
            card.append(
                element('h5', '', item.missing_item_or_scenario),
                element('p', 'record-copy', item.customer_guidance)
            );
            if (item.where_to_obtain_or_next_step) {
                const next = element('p', 'guidance-next');
                next.append(element('strong', '', 'Next step: '), document.createTextNode(item.where_to_obtain_or_next_step));
                card.append(next);
            }
            card.append(statusBadge(item.verification_status));
            const source = safeLink(item.source_url, `${t('source')} ↗`, 'record-source');
            if (source) card.append(source);
            list.append(card);
        });
        panel.append(list);
        return panel;
    }

    function renderDetail() {
        const path = activeSubcategory;
        if (!path) return renderPathwayList();

        const wrapper = element('div', 'detail-view');
        const back = element('button', 'back-button', '← All pathways');
        back.type = 'button';
        back.addEventListener('click', () => {
            activeSubcategory = null;
            render();
        });
        const crumb = element('p', 'detail-breadcrumb', `${currentService().service_name}  /  ${path.subcategory_name}`);
        const heading = element('div', 'detail-title-row');
        const title = element('div', '');
        title.append(
            element('p', 'eyebrow', path.subcategory_id),
            element('h4', '', path.subcategory_name)
        );
        heading.append(title, statusBadge(path.verification_status));
        wrapper.append(back, crumb, heading, renderTabBar());

        const panelMap = {
            overview: renderOverview,
            documents: renderDocuments,
            eligibility: renderEligibility,
            guidance: renderMissingGuidance
        };
        wrapper.append(panelMap[activeTab](path));
        serviceBody.replaceChildren(wrapper);
    }

    function render() {
        renderServiceNavigation();
        renderServiceHeader();
        if (activeSubcategory) renderDetail();
        else renderPathwayList();
    }

    searchInput.addEventListener('input', () => {
        searchQuery = searchInput.value.trim().toLocaleLowerCase();
        if (activeSubcategory) activeSubcategory = null;
        renderPathwayList();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) {
            event.preventDefault();
            searchInput.focus();
        }
        if (event.key === 'Escape' && document.activeElement === searchInput) {
            searchInput.value = '';
            searchQuery = '';
            renderPathwayList();
            searchInput.blur();
        }
    });

    setupLanguageChangeListener();
    render();
}());
