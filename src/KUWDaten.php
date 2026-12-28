<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of KUWDaten
 *
 * @author andre
 */
class KUWDaten {
    private $startDate;
    private $endTime;
    private $endDateTime;
    private $classTitle;
    private $title;
    private $location;
    private $remarks;
    private $uid;
    private $isCanceled= false;
    private $isEntryFromParents= false;
    
    public function setStartDate(\DateTime $startDate)
    {
        $this->startDate= $startDate;
    }
    
    public function getStartDate() : \DateTime
    {
        return $this->startDate;
    }

    public function setEndTime(string $endTime)
    {
        $this->endTime= $endTime;
    }
    
    public function getEndTime(): ?string
    {
        return $this->endTime;
    }
    
    /** End of the meeting in ChurchTools, used when no valid end time was filled in */
    public function setEndDateTime(\DateTime $endDateTime)
    {
        $this->endDateTime= $endDateTime;
    }

    public function getEndDateTime(): ?\DateTime
    {
        // Free text like "2 Std" has no usable end time
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) $this->endTime, $matches))
        {
            $retVal= clone $this->getStartDate();
            $retVal->setTime((int) $matches[1], (int) $matches[2]);
            return $retVal;
        }
        if ($this->endDateTime != null && $this->endDateTime > $this->getStartDate())
        {
            $retVal= clone $this->endDateTime;
            return $retVal->setTimezone($this->getStartDate()->getTimezone());
        }
        return null;
    }

    /** End for the HTML page: the text filled in, or else the end of the meeting */
    public function getEndLabel(): ?string
    {
        if ($this->endTime != null && $this->endTime != "")
        {
            return $this->endTime;
        }
        $end= $this->getEndDateTime();
        if ($end == null)
        {
            return null;
        }
        $isSameDay= $end->format("Ymd") == $this->getStartDate()->format("Ymd");
        return $end->format($isSameDay ? "H:i" : "d.m.Y H:i");
    }
    
    public function setTitle(string $title)
    {
        $this->title= $title;
    }
    
    public function getTitle(): ?string
    {
        return $this->title;
    }
    
    public function setClassTitle(string $classTitle)
    {
        $this->classTitle= $classTitle;
    }
    
    public function getClassTitle(): ?string
    {
        return $this->classTitle;
    }
    
    public function setLocation(string $location)
    {
        $this->location= $location;
    }
    
    public function getLocation(): ?string
    {
        return $this->location;
    }
    
    public function setRemarks(string $remarks)
    {
        $this->remarks= $remarks;
    }
    
    public function getRemarks(): ?string
    {
        return $this->remarks;
    }
    
    public function setIsCanceled(bool $isCanceled)
    {
        $this->isCanceled= $isCanceled;
    }
    
    public function isCanceled() :bool
    {
        return $this->isCanceled;
    }
    
    public function isEntryFromParents() :bool
    {
        return $this->isEntryFromParents;
    }
    
    public function setIsEntryFromParents(bool $isEntryFromParents)
    {
        $this->isEntryFromParents= $isEntryFromParents;
    }
    
    public function setUID(string $uid)
    {
        $this->uid= $uid;
    }
    
    public function getUID() : string
    {
        return $this->uid;
    }

    /** Plain data for the cache */
    public function toArray(): array
    {
        return [
            'uid' => $this->uid,
            'startDate' => $this->startDate->format(\DateTime::ATOM),
            'endTime' => $this->endTime,
            'endDateTime' => $this->endDateTime?->format(\DateTime::ATOM),
            'classTitle' => $this->classTitle,
            'title' => $this->title,
            'location' => $this->location,
            'remarks' => $this->remarks,
            'isCanceled' => $this->isCanceled,
            'isEntryFromParents' => $this->isEntryFromParents,
        ];
    }

    public static function fromArray(array $data): KUWDaten
    {
        $entry= new KUWDaten();
        $entry->uid= $data['uid'];
        $entry->startDate= new \DateTime($data['startDate']);
        $entry->endTime= $data['endTime'];
        // Not in cache files of version 1.0.0
        $entry->endDateTime= isset($data['endDateTime']) ? new \DateTime($data['endDateTime']) : null;
        $entry->classTitle= $data['classTitle'];
        $entry->title= $data['title'];
        $entry->location= $data['location'];
        $entry->remarks= $data['remarks'];
        $entry->isCanceled= $data['isCanceled'];
        $entry->isEntryFromParents= $data['isEntryFromParents'];
        return $entry;
    }
}
