<?php

namespace App\Contracts;

interface DocumentDirectoryAdapter
{
    public function department(): string;

    public function title(): string;

    public function storageFoldersHeading(): string;

    public function storagePanelTitle(): string;

    /** @return array<string, string> Map of section_key => Section Label */
    public function sections(): array;

    public function perPage(): int;

    public function supportsCreateCompany(): bool;

    /** @return array<string, array{label: string, section_key: string, has_validity_hint: bool}> */
    public function archiveDocumentTypes(): array;
}
