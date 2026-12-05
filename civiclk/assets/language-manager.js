/**
 * Multilingual System for CivicLK
 * Supports: English (en), Tamil (ta), Sinhala (si)
 * 
 * This module handles all language switching and translation for the website
 */

class LanguageManager {
    constructor() {
        this.translations = null;
        this.currentLanguage = this.getStoredLanguage() || 'en';
        this.defaultLanguage = 'en';
        this.init();
    }

    /**
     * Initialize the language manager
     */
    async init() {
        try {
            // Load translations from JSON file
            const response = await fetch('assets/translations.json');
            if (!response.ok) {
                throw new Error('Failed to load translations');
            }
            this.translations = await response.json();
            
            // Apply current language
            this.setLanguage(this.currentLanguage);
            
            // Create language switcher UI
            this.createLanguageSwitcher();
            
            // Listen for language change events
            this.setupLanguageChangeListener();
        } catch (error) {
            console.error('Error initializing language manager:', error);
        }
    }

    /**
     * Get stored language preference from localStorage
     */
    getStoredLanguage() {
        try {
            return localStorage.getItem('civiclk-language') || 'en';
        } catch (e) {
            return 'en';
        }
    }

    /**
     * Set and store language preference
     */
    setLanguage(lang) {
        if (!this.translations || !this.translations[lang]) {
            console.warn(`Language ${lang} not supported, falling back to English`);
            lang = this.defaultLanguage;
        }

        this.currentLanguage = lang;
        
        // Store preference
        try {
            localStorage.setItem('civiclk-language', lang);
        } catch (e) {
            console.warn('Could not store language preference');
        }

        // Set document language attribute
        document.documentElement.lang = this.getLanguageCode(lang);
        document.documentElement.dir = this.getTextDirection(lang);

        // Apply translations
        this.applyTranslations();

        // Dispatch event for components that need to know about language change
        window.dispatchEvent(new CustomEvent('language-changed', { detail: { language: lang } }));
    }

    /**
     * Get HTML lang attribute value
     */
    getLanguageCode(lang) {
        const codes = {
            'en': 'en',
            'ta': 'ta',
            'si': 'si'
        };
        return codes[lang] || 'en';
    }

    /**
     * Get text direction (LTR or RTL)
     */
    getTextDirection(lang) {
        // All these languages are LTR
        return 'ltr';
    }

    /**
     * Get human-readable language name
     */
    getLanguageName(lang) {
        const names = {
            'en': 'English',
            'ta': 'தமிழ்',
            'si': 'සිංහල'
        };
        return names[lang] || lang;
    }

    /**
     * Apply translations to the entire document
     */
    applyTranslations() {
        if (!this.translations || !this.translations[this.currentLanguage]) {
            return;
        }

        const trans = this.translations[this.currentLanguage];

        // Update all elements with data-i18n attribute
        document.querySelectorAll('[data-i18n]').forEach(element => {
            const key = element.getAttribute('data-i18n');
            const text = this.getTranslation(key);
            
            if (text) {
                // Check if element should have HTML content (like footer credits)
                if (element.hasAttribute('data-i18n-html')) {
                    element.innerHTML = text;
                } else {
                    element.textContent = text;
                }
            }
        });

        // Update all elements with data-i18n-attr attribute (for attributes like placeholder)
        document.querySelectorAll('[data-i18n-attr]').forEach(element => {
            const attrs = element.getAttribute('data-i18n-attr').split('|');
            attrs.forEach(attr => {
                const [attrName, key] = attr.split(':');
                const text = this.getTranslation(key);
                if (text) {
                    element.setAttribute(attrName.trim(), text);
                }
            });
        });

        // Update specific UI elements that may not use data attributes
        this.updateSpecialElements();
    }

    /**
     * Update special UI elements that need programmatic updates
     */
    updateSpecialElements() {
        // Update any dynamically created elements or those with complex content
        const trans = this.translations[this.currentLanguage];
        
        // Add any special update logic here for elements that can't use data attributes
        const introSteps = document.querySelectorAll('.intro-steps > div');
        if (introSteps.length > 0) {
            const steps = trans.intro_strip;
            if (steps) {
                introSteps[0].innerHTML = `<span>01</span><p><strong>${steps.step1_title}</strong>${steps.step1_desc}</p>`;
                introSteps[1].innerHTML = `<span>02</span><p><strong>${steps.step2_title}</strong>${steps.step2_desc}</p>`;
                introSteps[2].innerHTML = `<span>03</span><p><strong>${steps.step3_title}</strong>${steps.step3_desc}</p>`;
            }
        }
    }

    /**
     * Get translation by dot-notation key
     * Example: "header.nav_home" returns the value from translations[currentLanguage].header.nav_home
     */
    getTranslation(key) {
        if (!this.translations || !this.translations[this.currentLanguage]) {
            return key;
        }

        const trans = this.translations[this.currentLanguage];
        const keys = key.split('.');
        let value = trans;

        for (let k of keys) {
            if (value && typeof value === 'object' && k in value) {
                value = value[k];
            } else {
                return key; // Return key if translation not found
            }
        }

        return value || key;
    }

    /**
     * Create language switcher UI
     */
    createLanguageSwitcher() {
        // Check if switcher already exists
        if (document.getElementById('language-switcher')) {
            return;
        }

        const switcher = document.createElement('div');
        switcher.id = 'language-switcher';
        switcher.className = 'language-switcher';
        
        const languages = [
            { code: 'en', name: 'English' },
            { code: 'ta', name: 'தமிழ்' },
            { code: 'si', name: 'සිංහල' }
        ];

        languages.forEach(lang => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `lang-btn ${lang.code === this.currentLanguage ? 'active' : ''}`;
            button.textContent = lang.name;
            button.setAttribute('data-language', lang.code);
            button.setAttribute('aria-label', `Switch to ${lang.name}`);
            
            button.addEventListener('click', () => {
                this.setLanguage(lang.code);
                this.updateSwitcherUI();
            });

            switcher.appendChild(button);
        });

        // Add switcher to header after brand
        const topbar = document.querySelector('.topbar-container');
        if (topbar) {
            // Insert after brand element
            const brand = topbar.querySelector('.brand');
            if (brand && brand.nextElementSibling) {
                brand.nextElementSibling.parentNode.insertBefore(switcher, brand.nextElementSibling);
            } else {
                topbar.appendChild(switcher);
            }
        }

        this.updateSwitcherUI();
    }

    /**
     * Update language switcher UI to show active language
     */
    updateSwitcherUI() {
        const buttons = document.querySelectorAll('.lang-btn');
        buttons.forEach(btn => {
            if (btn.getAttribute('data-language') === this.currentLanguage) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }

    /**
     * Setup listener for language change events from other sources
     */
    setupLanguageChangeListener() {
        window.addEventListener('language-changed', (e) => {
            // Trigger any other updates needed
            console.log('Language changed to:', e.detail.language);
        });
    }
}

// Initialize language manager when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        window.languageManager = new LanguageManager();
    });
} else {
    window.languageManager = new LanguageManager();
}
