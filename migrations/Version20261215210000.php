<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create editable fundraisers and import the published 2026 Obo donor campaign';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fundraiser (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(180) NOT NULL, body LONGTEXT NOT NULL, language VARCHAR(2) NOT NULL, email_footer LONGTEXT DEFAULT NULL, published TINYINT NOT NULL, UNIQUE INDEX UNIQ_6B7F53E1989D9B62 (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $fields = [
            ['id' => 'donor_information', 'type' => 'heading', 'label' => '1. INFORMATIONS SUR LE DONATEUR'],
            ['id' => 'donor_name', 'type' => 'text', 'label' => "Nom et prénom(s) / Nom de l'organisation", 'required' => true],
            ['id' => 'address', 'type' => 'text', 'label' => 'Adresse / Localisation'],
            ['id' => 'phone', 'type' => 'tel', 'label' => 'Téléphone'],
            ['id' => 'email', 'type' => 'email', 'label' => 'Adresse e-mail', 'required' => true],
            ['id' => 'donor_type', 'type' => 'radio', 'label' => 'Type de donateur :', 'choices' => ['Individuel', 'Organisation', 'Entreprise', 'Autre']],
            ['id' => 'contribution_area', 'type' => 'heading', 'label' => '2. CONTRIBUTION ENVISAGÉE'],
            ['id' => 'support', 'type' => 'checkbox', 'label' => 'Articles / Activités à soutenir', 'required' => true,
                'help' => "Quel domaine souhaitez-vous soutenir ?\n(Cochez une ou plusieurs cases.)", 'choices' => [
                    'Jeux éducatifs et objets ludiques', 'Tables et chaises pour les enfants', 'Uniformes scolaires',
                    'Prise en charge des éducatrices volontaires', 'Autre contribution (à préciser)',
                ]],
            ['id' => 'support_details', 'type' => 'textarea', 'label' => 'Précisions sur les articles ou activités que vous souhaitez soutenir :'],
            ['id' => 'contribution_heading', 'type' => 'heading', 'label' => '3. NATURE ET VALEUR DE LA CONTRIBUTION'],
            ['id' => 'contribution', 'type' => 'checkbox', 'label' => 'Type de contribution :', 'choices' => [
                'Don en nature (articles, équipements, matériels, etc.)',
                'Don Financier (espèces ou transfert électronique)',
                'Engagement de soutien ultérieur',
            ]],
            ['id' => 'financial', 'type' => 'heading', 'label' => 'Si don financier :'],
            ['id' => 'amount', 'type' => 'number', 'label' => 'Montant promis ou versé :', 'unit' => 'FCFA'],
            ['id' => 'amount_words', 'type' => 'text', 'label' => 'Montant en lettres :'],
            ['id' => 'payment_date', 'type' => 'date', 'label' => 'Date du versement :'],
            ['id' => 'payment', 'type' => 'radio', 'label' => 'Moyen de paiement :', 'choices' => ['Compte bancaire TRIP', 'Orange Money', 'Autre :']],
            ['id' => 'payment_other', 'type' => 'text', 'label' => 'Autre :'],
            ['id' => 'goods', 'type' => 'heading', 'label' => 'Si don en nature :'],
            ['id' => 'goods_details', 'type' => 'textarea', 'label' => 'Description des articles et quantités :'],
            ['id' => 'goods_value', 'type' => 'number', 'label' => 'Valeur estimative du don (facultatif) :', 'unit' => 'FCFA'],
            ['id' => 'commitment', 'type' => 'heading', 'label' => '4. ENGAGEMENT DU DONATEUR'],
            ['id' => 'signed_name', 'type' => 'text', 'label' => 'Je soussigné(e),', 'required' => true,
                'help' => ", confirme mon intention de contribuer à la Campagne de Noël 2026 en faveur des enfants des jardins d'Obo, selon les modalités indiquées dans cette fiche."],
            ['id' => 'signed_date', 'type' => 'date', 'label' => 'Date :', 'required' => true],
            ['id' => 'signature', 'type' => 'text', 'label' => 'Signature du donateur :', 'required' => true],
            ['id' => 'privacy', 'type' => 'heading', 'label' => '6. ENGAGEMENT DE CONFIDENTIALITÉ ET PROTECTION DES DONNÉES'],
            ['id' => 'privacy_commitment', 'type' => 'note', 'label' => "TRIP s'engage à garantir la confidentialité des informations personnelles fournies par les donateurs dans le cadre de cette campagne."],
            ['id' => 'privacy_use', 'type' => 'note', 'label' => "Les informations collectées seront utilisées exclusivement pour la gestion, le suivi et la documentation des contributions liées à la Campagne de Noël 2026 pour les enfants des jardins d'Obo."],
            ['id' => 'privacy_access', 'type' => 'note', 'label' => "L'accès à ces informations sera strictement limité aux membres du personnel de TRIP dûment autorisés et compétents, dans le cadre de leurs responsabilités. Elles ne seront ni divulguées ni partagées avec des personnes non autorisées."],
        ];
        $form = htmlspecialchars(json_encode(['submit' => 'Envoyer', 'fields' => $fields], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), \ENT_QUOTES, 'UTF-8');
        $body = <<<HTML
            <p><strong>TERIMBERE RURAL INTEGRATED PARTNERSHIP (TRIP)</strong></p>
            <h2>CAMPAGNE DE NOËL 2026 – POUR LES ENFANTS DES JARDINS D'OBO</h2>
            <p>Période de la campagne : du 10 au 31 décembre 2026</p>
            <p><img src="/images/articles/trip-education-impact/img20.jpg" alt="" loading="lazy"></p>
            <blockquote><p>« Celui qui a pitié du pauvre prête à l'Éternel, qui lui rendra selon son œuvre. » – Proverbes 19:17</p></blockquote>
            <div data-fundraiser-form="$form"></div>
            <p><strong>TERIMBERE RURAL INTEGRATED PARTNERSHIP (TRIP)</strong><br>Ensemble, semons l'espoir pour l'avenir des enfants des jardins d'Obo.</p>
            HTML;
        $footer = <<<'TEXT'
            5. RÉSERVÉ À L'ADMINISTRATION DE TRIP
            Nom de l'agent ayant enregistré la souscription :
            Date de réception :
            Contribution effectivement reçue :
            Observation :
            Signature de l'agent :
            TEXT;

        $this->addSql('INSERT INTO fundraiser (title, slug, body, language, email_footer, published) VALUES (?, ?, ?, ?, ?, 1)', [
            "FICHE D'INSCRIPTION ET DE SOUSCRIPTION DES DONATEURS", 'noel-2026-obo', $body, 'fr', $footer,
        ]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE fundraiser');
    }
}
